<?php

namespace App\Game\Siege;

use App\Game\Board\Board;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\Rand;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/**
 * Siege: hold the Reactor Core of the classic map against twenty waves. Between waves you build (Towers, Barricades,
 * Depots, Mines), upgrade and sell, and set your Champion down on any open tile; then the wave walks in (`WaveSim`).
 * One seat, always awaited; it ends when the lives run out (no winner) or the last wave is held (seat 1 wins).
 */
final class SiegeEngine implements GameEngine
{
    /** @var array<string, array{kind: string, level: int, spent: int}> tile => structure */
    public array $structures = [];

    /** @var array<string, array{spent: int}> edge key (`Board::edgeKey`) => the barricade standing on it */
    public array $barricades = [];

    public ?string $championHex = null;

    public int $wave = 0;

    public int $lives;

    public int $gold;

    public int $reaped = 0;

    public int $kills = 0;

    /** @var list<string> the boons taken so far (`siege.json` `boons`) */
    public array $boons = [];

    /** @var ?list<string> three boons waiting to be chosen from (after every `boon_every`th wave held), which hold the next wave back */
    public ?array $offer = null;

    /** The Champion's ability is armed: it goes off in the next wave (once the enemy is close enough). */
    public bool $armed = false;

    /** Waves the ability still has to rest after it went off; 0 when it is ready. */
    public int $abilityCd = 0;

    /** @var ?array<string, mixed> the last wave played, for the replay */
    public ?array $last = null;

    private readonly SiegeMap $map;

    /** The day (`Y-m-d`, UTC) of the daily siege this is, or null for an ordinary one (`Daily`). */
    public ?string $daily = null;

    /** The week (`o-\WW`, UTC) of the weekly siege this is, or null (`Weekly`): played by that week's rules. */
    public ?string $weekly = null;

    /** Two players defend together (`GameService::startSiege(coop: true)`): one board, one purse and the same lives; a wave goes when both are ready. */
    public bool $coop = false;

    /** How many players have taken a seat (1, or 2 once a partner has joined a co-op siege). */
    public int $present = 1;

    /** @var list<int> the seats that are ready for the next wave */
    public array $ready = [];

    /** @var array<string, string> who each shooter aims at (`siege.json` `targeting`), by its tile; `champion` for the Champion; a missing one is the default, `first` */
    public array $targets = [];

    /** @var array<string, int> the damage each kind of shooter has dealt over the siege (`champion`, `tower`, `mortar`...), for the result page */
    public array $credit = [];

    /** @var list<array{wave: int, kills: int, leaked: int, lives_lost: int, mutator: ?string}> how every wave went */
    public array $history = [];

    /** @param  bool  $endless  no last wave: it goes on until the core falls, and the waves held are the score */
    public function __construct(public readonly int $seed, public readonly string $champion, private readonly UnitRegistry $units, private readonly SiegeRules $rules, public bool $endless = false)
    {
        $rules->champion($champion);
        $this->map = new SiegeMap($rules->radius());
        $this->lives = (int) $rules->d['lives'];
        $this->gold = (int) $rules->d['gold'];
    }

    public function map(): SiegeMap
    {
        return $this->map;
    }

    public function rules(): SiegeRules
    {
        return $this->rules;
    }

    public function awaitedSeat(): int
    {
        return 1;
    }

    public function isAnswering(): bool
    {
        return false;
    }

    public function isFinished(): bool
    {
        return $this->lives <= 0 || (! $this->endless && $this->wave >= $this->rules->waves());
    }

    public function turnNumber(): int
    {
        return $this->wave;
    }

    public function winnerSeat(): ?int
    {
        return $this->isFinished() && $this->lives > 0 ? 1 : null;
    }

    /** Waves held so far: the score. */
    public function held(): int
    {
        return $this->lives > 0 ? $this->wave : max(0, $this->wave - 1);
    }

    /** @return array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>} */
    public function nextWave(): array
    {
        return (new Waves($this->units, $this->rules))->wave($this->seed, $this->wave + 1);
    }

    /** @return ?array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>} the wave after the next, for a look ahead; null when the next is the last */
    public function waveAfter(): ?array
    {
        return $this->wave + 2 > $this->rules->waves() ? null : (new Waves($this->units, $this->rules))->wave($this->seed, $this->wave + 2);
    }

    /** A partner takes the second seat of a co-op siege. */
    public function join(): void
    {
        if (! $this->coop || $this->present >= 2) {
            throw new RuleViolation('There is no seat to take.');
        }
        $this->present = 2;
        $this->ready = [];
    }

    private function mine(int $seat): bool
    {
        return $seat === 1 || ($this->coop && $seat === 2 && $this->present === 2);
    }

    public function act(int $seat, array $action): array
    {
        if (! $this->mine($seat)) {
            throw new RuleViolation('This is not your siege.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('The siege is over.');
        }

        if (in_array($action['type'] ?? null, ['build', 'build_wall', 'sell_wall', 'upgrade', 'sell', 'place', 'arm_ability'], true)) {
            $this->ready = [];   // the plan changed: a partner's ready no longer stands
        }

        return match ($action['type'] ?? null) {
            'build' => $this->build((string) ($action['kind'] ?? ''), $this->hex($action)),
            'build_wall' => $this->buildWall($this->hex($action), $this->hex($action, 'to')),
            'sell_wall' => $this->sellWall($this->hex($action), $this->hex($action, 'to')),
            'upgrade' => $this->upgrade($this->hex($action)),
            'sell' => $this->sell($this->hex($action)),
            'place' => $this->place($this->hex($action)),
            'pick_boon' => $this->pickBoon((string) ($action['boon'] ?? '')),
            'skip_boon' => $this->skipBoon(),
            'arm_ability' => $this->armAbility(),
            'set_target' => $this->setTarget($this->hex($action), (string) ($action['mode'] ?? '')),
            'start_wave' => $this->ready($seat),
            default => throw new RuleViolation('Unknown action.'),
        };
    }

    /** @return list<Event> the keep falls: the waves held so far are the score */
    public function quit(int $seat): array
    {
        if (! $this->mine($seat)) {
            throw new RuleViolation('This is not your siege.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('The siege is over.');
        }
        $this->lives = 0;

        return [new Event('siege_quit', ['wave' => $this->wave, 'held' => $this->held()])];
    }

    public function forceAdvance(): array
    {
        if ($this->offer !== null) {
            $this->skipBoon();
        }

        return $this->startWave();
    }

    /** @param  array<string, mixed>  $action */
    private function hex(array $action, string $field = 'hex'): Hex
    {
        try {
            return Hex::fromKey((string) ($action[$field] ?? ''));
        } catch (\InvalidArgumentException) {
            throw new RuleViolation('Pick a tile.');
        }
    }

    /** @return list<Event> */
    private function build(string $kind, Hex $hex): array
    {
        if (! isset($this->rules->d['structures'][$kind])) {
            throw new RuleViolation('Nothing like that can be built.');
        }
        if ($kind === 'barricade') {
            throw new RuleViolation('A barricade stands on the edge between two tiles.');
        }
        $max = (int) ($this->rules->structure($kind)['max'] ?? 0);
        if ($max > 0 && count(array_filter($this->structures, fn (array $s) => $s['kind'] === $kind)) >= $max) {
            throw new RuleViolation("Only {$max} may stand.");
        }
        if (isset($this->rules->d['allowed_kinds']) && ! in_array($kind, $this->rules->d['allowed_kinds'], true)) {
            throw new RuleViolation('This week\'s siege does not allow that.');
        }
        $this->assertFree($hex);
        $cost = (int) $this->rules->level($kind, 1)['cost'];
        $this->pay($cost);
        $this->structures[$hex->key()] = ['kind' => $kind, 'level' => 1, 'spent' => $cost];
        if ($kind !== 'mine' && ! $this->pathsOpen()) {
            unset($this->structures[$hex->key()]);
            $this->gold += $cost;
            throw new RuleViolation('That would close the last way to the core.');
        }

        return [new Event('built', ['kind' => $kind, 'hex' => $hex->key()])];
    }

    /** @return list<Event> a Barricade on the edge between two neighbouring tiles (it does not take a tile) */
    private function buildWall(Hex $a, Hex $b): array
    {
        $edge = Board::edgeKey($a, $b);
        if ($a->distanceTo($b) !== 1 || ! $this->map->board->grid->contains($a) || ! $this->map->board->grid->contains($b)) {
            throw new RuleViolation('A barricade stands between two neighbouring tiles.');
        }
        if ($this->map->board->hasWall($a, $b) || isset($this->barricades[$edge])) {
            throw new RuleViolation('There is a wall there already.');
        }
        if (count($this->barricades) >= $this->maxBarricades()) {
            throw new RuleViolation("You can only keep {$this->maxBarricades()} barricades standing.");
        }
        $cost = (int) $this->rules->level('barricade', 1)['cost'];
        $this->pay($cost);
        $this->barricades[$edge] = ['spent' => $cost];
        if (! $this->pathsOpen()) {
            unset($this->barricades[$edge]);
            $this->gold += $cost;
            throw new RuleViolation('That would close the last way to the core.');
        }

        return [new Event('built', ['kind' => 'barricade', 'hex' => $a->key(), 'to' => $b->key()])];
    }

    /** @return list<Event> */
    private function sellWall(Hex $a, Hex $b): array
    {
        $edge = Board::edgeKey($a, $b);
        $s = $this->barricades[$edge] ?? throw new RuleViolation('There is no barricade there.');
        unset($this->barricades[$edge]);
        $refund = $this->refund($s['spent']);
        $this->gold += $refund;

        return [new Event('sold', ['kind' => 'barricade', 'hex' => $a->key(), 'to' => $b->key(), 'gold' => $refund])];
    }

    /** What selling something gives back: half of what was spent, more with Salvage Rights. */
    public function refund(int $spent): int
    {
        return intdiv($spent * (50 + $this->boon('refund_pct')), 100);
    }

    /** The sum of one effect over the boons taken. */
    public function boon(string $effect): int
    {
        $sum = 0;
        foreach ($this->boons as $id) {
            $sum += (int) ($this->rules->d['boons'][$id]['effects'][$effect] ?? 0);
        }

        return $sum;
    }

    /** `$n` changed by `$pct` percent (negative to cut). */
    private function pct(int $n, int $pct): int
    {
        return intdiv($n * (100 + $pct), 100);
    }

    /** After every `boon_every`th wave you hold, three boons you do not have yet are laid out (the same three for a seed). */
    private function maybeOffer(int $n): void
    {
        $every = (int) ($this->rules->d['boon_every'] ?? 0);
        if ($every <= 0 || $n % $every !== 0 || $this->lives <= 0 || $this->isFinished()) {
            return;
        }
        $pool = array_values(array_diff(array_keys($this->rules->d['boons'] ?? []), $this->boons));
        $offer = [];
        for ($i = 0; $i < 3 && $pool !== []; $i++) {
            $k = Rand::draw($this->seed, 5000 + $n * 10 + $i, count($pool));
            $offer[] = $pool[$k];
            array_splice($pool, $k, 1);
        }
        $this->offer = $offer === [] ? null : $offer;
    }

    /** @return list<Event> */
    private function pickBoon(string $id): array
    {
        if ($this->offer === null || ! in_array($id, $this->offer, true)) {
            throw new RuleViolation('That is not on offer.');
        }
        $this->boons[] = $id;
        $this->offer = null;
        // the ones that pay out at once do so now, from this boon alone
        $effects = $this->rules->d['boons'][$id]['effects'] ?? [];
        $this->gold += (int) ($effects['gold_now'] ?? 0);
        $this->lives = min((int) $this->rules->d['lives'], $this->lives + (int) ($effects['lives_now'] ?? 0));

        return [new Event('boon', ['boon' => $id])];
    }

    /** @return list<Event> */
    private function skipBoon(): array
    {
        if ($this->offer === null) {
            throw new RuleViolation('Nothing is on offer.');
        }
        $this->offer = null;
        $this->gold += (int) ($this->rules->d['boon_skip_gold'] ?? 0);

        return [new Event('boon', ['boon' => null])];
    }

    /** How many barricades may stand at once. */
    public function maxBarricades(): int
    {
        return (int) ($this->rules->d['max_barricades'] ?? 8) + $this->boon('barricade_cap');
    }

    /** @return list<Event> */
    private function upgrade(Hex $hex): array
    {
        $s = $this->structures[$hex->key()] ?? throw new RuleViolation('There is nothing there to upgrade.');
        if ($s['level'] >= $this->rules->maxLevel($s['kind'])) {
            throw new RuleViolation('It is as good as it gets.');
        }
        $cost = (int) $this->rules->level($s['kind'], $s['level'] + 1)['cost'];
        $this->pay($cost);
        $this->structures[$hex->key()] = ['kind' => $s['kind'], 'level' => $s['level'] + 1, 'spent' => $s['spent'] + $cost];

        return [new Event('upgraded', ['kind' => $s['kind'], 'hex' => $hex->key(), 'level' => $s['level'] + 1])];
    }

    /** @return list<Event> */
    private function sell(Hex $hex): array
    {
        $s = $this->structures[$hex->key()] ?? throw new RuleViolation('There is nothing there to sell.');
        unset($this->structures[$hex->key()], $this->targets[$hex->key()]);
        $refund = $this->refund($s['spent']);
        $this->gold += $refund;

        return [new Event('sold', ['kind' => $s['kind'], 'hex' => $hex->key(), 'gold' => $refund])];
    }

    /** @return list<Event> */
    private function place(Hex $hex): array
    {
        if ($this->championHex === $hex->key()) {
            return [];
        }
        $was = $this->championHex;
        $this->championHex = null;
        try {
            $this->assertFree($hex);
        } catch (RuleViolation $e) {
            $this->championHex = $was;
            throw $e;
        }
        $this->championHex = $hex->key();
        if (! $this->pathsOpen()) {
            $this->championHex = $was;
            throw new RuleViolation('That would close the last way to the core.');
        }

        return [new Event('placed', ['hex' => $hex->key()])];
    }

    /** @return list<Event> arm the ability, or put it away again (a toggle) */
    /** @return list<Event> a free choice at any time: what the shooter on this tile (or the Champion) goes for first */
    private function setTarget(Hex $hex, string $mode): array
    {
        if (! in_array($mode, $this->rules->d['targeting'] ?? [], true)) {
            throw new RuleViolation('It cannot aim like that.');
        }
        $isChampion = $this->championHex === $hex->key();
        $s = $this->structures[$hex->key()] ?? null;
        if (! $isChampion && ($s === null || ! in_array($s['kind'], ['post', ...array_keys(array_filter($this->rules->d['structures'], fn (array $x) => isset($x['levels'][0]['every'])))], true))) {
            throw new RuleViolation('There is nothing there that shoots.');
        }
        $key = $isChampion ? 'champion' : $hex->key();
        if ($mode === 'first') {
            unset($this->targets[$key]);
        } else {
            $this->targets[$key] = $mode;
        }

        return [new Event('aimed', ['hex' => $hex->key(), 'mode' => $mode])];
    }

    private function armAbility(): array
    {
        if ($this->championHex === null) {
            throw new RuleViolation('Set your Champion down first.');
        }
        if ($this->abilityCd > 0) {
            throw new RuleViolation('Its ability is still resting.');
        }
        $this->armed = ! $this->armed;

        return [new Event('armed', ['armed' => $this->armed])];
    }

    /** @return list<Event> */
    /** @return list<Event> alone, the wave goes at once; with a partner, when both are ready (any other change takes the readiness back) */
    private function ready(int $seat): array
    {
        if (! $this->coop || $this->present < 2) {
            return $this->startWave();
        }
        if ($this->offer !== null) {
            throw new RuleViolation('Choose a boon first (or leave them).');
        }
        if (! in_array($seat, $this->ready, true)) {
            $this->ready[] = $seat;
        }
        if (count($this->ready) < $this->present) {
            return [new Event('ready', ['seat' => $seat])];
        }

        return $this->startWave();
    }

    private function startWave(): array
    {
        if ($this->offer !== null) {
            throw new RuleViolation('Choose a boon first (or leave them).');
        }
        $this->ready = [];
        $n = $this->wave + 1;
        $wave = $this->nextWave();
        $mines = [];
        foreach ($this->structures as $key => $s) {
            if ($s['kind'] === 'mine') {
                $mines[$key] = $this->pct((int) $this->rules->level('mine', $s['level'])['damage'], $this->boon('mine_damage_pct'));
            }
        }
        $before = ['lives' => $this->lives, 'gold' => $this->gold];
        $slow = $this->boon('enemy_slow_pct');
        $enemies = $slow === 0 ? $wave['enemies'] : array_map(fn (array $en) => [...$en, 'move' => $this->pct($en['move'], $slow)], $wave['enemies']);
        $r = WaveSim::run($this->map, $this->blocked(), $this->defenders(), $mines, $enemies, (int) $this->rules->d['spawn_every'], $this->reaped, $this->edges(), $this->rules->d, $this->armed && $this->abilityCd === 0 && $this->championHex !== null ? $this->rules->champion($this->champion)['ability'] : null);
        if ($r['ability'] !== null) {
            $this->armed = false;
            $this->abilityCd = (int) $this->rules->champion($this->champion)['ability']['cooldown'];
        } elseif ($this->abilityCd > 0) {
            $this->abilityCd--;
        }
        // what the siege units broke down stays broken: it has to be built again
        foreach ($r['wrecked'] as $key) {
            unset($this->barricades[$key]);
        }
        $income = 0;
        foreach ($this->structures as $s) {
            if ($s['kind'] === 'depot') {
                $income += (int) $this->rules->level('depot', $s['level'])['income'];
            }
        }
        $lifeBack = intdiv($r['reaped'], 10) - intdiv($this->reaped, 10);
        $this->reaped = $r['reaped'];
        $this->lives = max(0, min((int) $this->rules->d['lives'], $this->lives - $r['lives_lost'] + $lifeBack));
        $this->kills += $r['kills'];
        foreach ($r['credit'] as $hex => $dealt) {
            $label = $hex === $this->championHex ? 'champion' : ($this->structures[$hex]['kind'] ?? 'tower');
            $this->credit[$label] = ($this->credit[$label] ?? 0) + $dealt;
        }
        $this->history[] = ['wave' => $n, 'kills' => $r['kills'], 'leaked' => $r['leaked'], 'lives_lost' => $r['lives_lost'], 'mutator' => $wave['mutator']];
        $this->wave = $n;
        $this->maybeOffer($n);
        $held = $this->lives > 0;
        $earned = $r['bounty'] + ($held ? (int) $this->rules->d['wave_bonus'] + $income + $this->boon('income') : 0);
        $this->gold += $earned;
        $this->last = [...$r, 'wave' => $n, 'before' => $before, 'earned' => $earned, 'income' => $held ? $income : 0, 'life_back' => $lifeBack, 'lanes' => $wave['lanes'], 'mutator' => $wave['mutator']];

        return [new Event('wave', ['wave' => $n, 'kills' => $r['kills'], 'leaked' => $r['leaked'], 'lives' => $this->lives, 'gold' => $this->gold])];
    }

    /** The barricades as a set of edge keys. @return array<string, true> */
    public function edges(): array
    {
        return array_map(fn () => true, $this->barricades);
    }

    /** The tiles nobody walks on: every structure but a Mine, and the Champion. @return array<string, true> */
    public function blocked(): array
    {
        $out = [];
        foreach ($this->structures as $key => $s) {
            if ($s['kind'] !== 'mine') {
                $out[$key] = true;
            }
        }
        if ($this->championHex !== null) {
            $out[$this->championHex] = true;
        }

        return $out;
    }

    /** @return list<array{hex: string, damage: int, range: int, every: int, perk: ?string, champion: bool}> */
    public function defenders(): array
    {
        $out = [];
        if ($this->championHex !== null) {
            $c = $this->rules->champion($this->champion);
            $out[] = ['hex' => $this->championHex, 'damage' => $this->pct((int) $c['damage'], $this->boon('champion_damage_pct')), 'range' => (int) $c['range'] + $this->boon('champion_range'), 'every' => (int) $c['every'], 'perk' => $c['perk'], 'champion' => true, 'target' => $this->targets['champion'] ?? 'first'];
        }
        foreach ($this->structures as $key => $s) {
            if (isset($this->rules->structure($s['kind'])['levels'][0]['every'])) {   // a shooter: a Tower, Frost Tower, Mortar or Arc Tower
                $l = $this->rules->level($s['kind'], $s['level']);
                $out[] = ['hex' => (string) $key, 'damage' => $this->pct((int) $l['damage'], $this->boon('tower_damage_pct')), 'range' => (int) $l['range'] + $this->boon('tower_range'), 'every' => max(1, $this->pct((int) $l['every'], -$this->boon('tower_speed_pct'))), 'perk' => $l['perk'] ?? null, 'champion' => false, 'target' => $this->targets[(string) $key] ?? 'first'];
            } elseif ($s['kind'] === 'post') {
                // the Champion's Post: its Champion's reach, rate and perk, at a share of the damage
                $c = $this->rules->champion($this->champion);
                $out[] = ['hex' => (string) $key, 'damage' => intdiv((int) $c['damage'] * (int) $this->rules->level('post', $s['level'])['pct'], 100), 'range' => (int) $c['range'], 'every' => (int) $c['every'], 'perk' => $c['perk'], 'champion' => false, 'target' => $this->targets[(string) $key] ?? 'first'];
            }
        }

        return $out;
    }

    /** Can every corner still reach the core? */
    public function pathsOpen(): bool
    {
        $dist = $this->map->distances($this->blocked(), $this->edges());
        foreach ($this->map->spawns() as $s) {
            if (! isset($dist[$s->key()])) {
                return false;
            }
        }

        return true;
    }

    /**
     * The way the enemy will walk from each corner, as things stand.
     *
     * @return array<int, list<string>> lane => tiles from the corner to the core
     */
    public function paths(): array
    {
        $dist = $this->map->distances($this->blocked(), $this->edges());
        $edges = $this->edges();
        $out = [];
        foreach ($this->map->spawns() as $lane => $at) {
            $path = [$at->key()];
            for ($i = 0; $i < 200 && ! $at->equals(SiegeMap::core()); $i++) {
                $at = $this->map->next($at, $dist, $edges);
                if ($at === null) {
                    break;
                }
                $path[] = $at->key();
            }
            $out[$lane] = $path;
        }

        return $out;
    }

    private function assertFree(Hex $hex): void
    {
        if (! $this->map->buildable($hex)) {
            throw new RuleViolation('Nothing can stand there.');
        }
        if (isset($this->structures[$hex->key()]) || $this->championHex === $hex->key()) {
            throw new RuleViolation('That tile is taken.');
        }
    }

    private function pay(int $cost): void
    {
        if ($this->gold < $cost) {
            throw new RuleViolation("That costs {$cost} gold.");
        }
        $this->gold -= $cost;
    }

    public function toArray(): array
    {
        return [
            'seed' => $this->seed, 'champion' => $this->champion, 'wave' => $this->wave, 'lives' => $this->lives, 'gold' => $this->gold,
            'endless' => $this->endless, 'armed' => $this->armed, 'ability_cd' => $this->abilityCd, 'boons' => $this->boons, 'offer' => $this->offer, 'reaped' => $this->reaped, 'kills' => $this->kills, 'structures' => $this->structures, 'barricades' => $this->barricades, 'champion_hex' => $this->championHex, 'last' => $this->last, 'daily' => $this->daily, 'weekly' => $this->weekly, 'coop' => $this->coop, 'present' => $this->present, 'ready' => $this->ready, 'targets' => $this->targets, 'credit' => $this->credit, 'history' => $this->history,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, UnitRegistry $units, ?SiegeRules $rules = null): self
    {
        $e = new self((int) $d['seed'], (string) $d['champion'], $units, $rules ?? (isset($d['weekly']) ? Weekly::rules((string) $d['weekly']) : SiegeRules::default()), (bool) ($d['endless'] ?? false));
        $e->boons = $d['boons'] ?? [];
        $e->offer = $d['offer'] ?? null;
        $e->wave = (int) ($d['wave'] ?? 0);
        $e->lives = (int) ($d['lives'] ?? $e->lives);
        $e->gold = (int) ($d['gold'] ?? $e->gold);
        $e->armed = (bool) ($d['armed'] ?? false);
        $e->abilityCd = (int) ($d['ability_cd'] ?? 0);
        $e->reaped = (int) ($d['reaped'] ?? 0);
        $e->kills = (int) ($d['kills'] ?? 0);
        $e->daily = $d['daily'] ?? null;
        $e->weekly = $d['weekly'] ?? null;
        $e->coop = (bool) ($d['coop'] ?? false);
        $e->present = (int) ($d['present'] ?? 1);
        $e->ready = $d['ready'] ?? [];
        $e->targets = $d['targets'] ?? [];
        $e->credit = $d['credit'] ?? [];
        $e->history = $d['history'] ?? [];
        // saved before barricades stood on edges: a barricade on a tile is given back as its full price
        foreach ($d['structures'] ?? [] as $key => $s) {
            if ($s['kind'] === 'barricade') {
                $e->gold += (int) $s['spent'];

                continue;
            }
            $e->structures[$key] = $s;
        }
        $e->barricades = $d['barricades'] ?? [];
        $e->championHex = $d['champion_hex'] ?? null;
        $e->last = $d['last'] ?? null;

        return $e;
    }
}
