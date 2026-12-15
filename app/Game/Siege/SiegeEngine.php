<?php

namespace App\Game\Siege;

use App\Game\Board\Board;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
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

    /** The Champion's ability is armed: it goes off in the next wave (once the enemy is close enough). */
    public bool $armed = false;

    /** Waves the ability still has to rest after it went off; 0 when it is ready. */
    public int $abilityCd = 0;

    /** @var ?array<string, mixed> the last wave played, for the replay */
    public ?array $last = null;

    private readonly SiegeMap $map;

    public function __construct(public readonly int $seed, public readonly string $champion, private readonly UnitRegistry $units, private readonly SiegeRules $rules)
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
        return $this->lives <= 0 || $this->wave >= $this->rules->waves();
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

    /** @return array{lanes: list<int>, enemies: list<array<string, mixed>>} */
    public function nextWave(): array
    {
        return (new Waves($this->units, $this->rules))->wave($this->seed, $this->wave + 1);
    }

    public function act(int $seat, array $action): array
    {
        if ($seat !== 1) {
            throw new RuleViolation('This is not your siege.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('The siege is over.');
        }

        return match ($action['type'] ?? null) {
            'build' => $this->build((string) ($action['kind'] ?? ''), $this->hex($action)),
            'build_wall' => $this->buildWall($this->hex($action), $this->hex($action, 'to')),
            'sell_wall' => $this->sellWall($this->hex($action), $this->hex($action, 'to')),
            'upgrade' => $this->upgrade($this->hex($action)),
            'sell' => $this->sell($this->hex($action)),
            'place' => $this->place($this->hex($action)),
            'arm_ability' => $this->armAbility(),
            'start_wave' => $this->startWave(),
            default => throw new RuleViolation('Unknown action.'),
        };
    }

    /** @return list<Event> the keep falls: the waves held so far are the score */
    public function quit(int $seat): array
    {
        if ($seat !== 1) {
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
        $refund = intdiv($s['spent'], 2);
        $this->gold += $refund;

        return [new Event('sold', ['kind' => 'barricade', 'hex' => $a->key(), 'to' => $b->key(), 'gold' => $refund])];
    }

    /** How many barricades may stand at once. */
    public function maxBarricades(): int
    {
        return (int) ($this->rules->d['max_barricades'] ?? 8);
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
        unset($this->structures[$hex->key()]);
        $refund = intdiv($s['spent'], 2);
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
    private function startWave(): array
    {
        $n = $this->wave + 1;
        $wave = $this->nextWave();
        $mines = [];
        foreach ($this->structures as $key => $s) {
            if ($s['kind'] === 'mine') {
                $mines[$key] = (int) $this->rules->level('mine', $s['level'])['damage'];
            }
        }
        $before = ['lives' => $this->lives, 'gold' => $this->gold];
        $r = WaveSim::run($this->map, $this->blocked(), $this->defenders(), $mines, $wave['enemies'], (int) $this->rules->d['spawn_every'], $this->reaped, $this->edges(), $this->rules->d, $this->armed && $this->abilityCd === 0 && $this->championHex !== null ? $this->rules->champion($this->champion)['ability'] : null);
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
        $this->wave = $n;
        $held = $this->lives > 0;
        $earned = $r['bounty'] + ($held ? (int) $this->rules->d['wave_bonus'] + $income : 0);
        $this->gold += $earned;
        $this->last = [...$r, 'wave' => $n, 'before' => $before, 'earned' => $earned, 'income' => $held ? $income : 0, 'life_back' => $lifeBack, 'lanes' => $wave['lanes']];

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
            $out[] = ['hex' => $this->championHex, 'damage' => (int) $c['damage'], 'range' => (int) $c['range'], 'every' => (int) $c['every'], 'perk' => $c['perk'], 'champion' => true];
        }
        foreach ($this->structures as $key => $s) {
            if ($s['kind'] === 'tower') {
                $l = $this->rules->level('tower', $s['level']);
                $out[] = ['hex' => (string) $key, 'damage' => (int) $l['damage'], 'range' => (int) $l['range'], 'every' => (int) $l['every'], 'perk' => null, 'champion' => false];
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
            'armed' => $this->armed, 'ability_cd' => $this->abilityCd, 'reaped' => $this->reaped, 'kills' => $this->kills, 'structures' => $this->structures, 'barricades' => $this->barricades, 'champion_hex' => $this->championHex, 'last' => $this->last,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, UnitRegistry $units, ?SiegeRules $rules = null): self
    {
        $e = new self((int) $d['seed'], (string) $d['champion'], $units, $rules ?? SiegeRules::default());
        $e->wave = (int) ($d['wave'] ?? 0);
        $e->lives = (int) ($d['lives'] ?? $e->lives);
        $e->gold = (int) ($d['gold'] ?? $e->gold);
        $e->armed = (bool) ($d['armed'] ?? false);
        $e->abilityCd = (int) ($d['ability_cd'] ?? 0);
        $e->reaped = (int) ($d['reaped'] ?? 0);
        $e->kills = (int) ($d['kills'] ?? 0);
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
