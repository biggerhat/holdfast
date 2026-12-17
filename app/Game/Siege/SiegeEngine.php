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
    /** @var array<string, array{kind: string, level: int, spent: int, owner?: int}> tile => structure (`owner`: the seat that built it, 1 if missing) */
    public array $structures = [];

    /** @var array<string, array{spent: int, level?: int}> edge key (`Board::edgeKey`) => the barricade standing on it */
    public array $barricades = [];

    /** @var array<string, int> Health lost by each damaged structure (by tile) and barricade (by edge): it stays worn until it is repaired */
    public array $wear = [];

    /** @var array<string, int> tile or edge => waves it stays rubble: nothing can be built there, and a tile is slow to cross */
    public array $rubble = [];

    /** @var array<string, int> tile => how many enemies have fallen there (fading): later waves steer clear of it */
    public array $deaths = [];

    /**
     * What each defender owns: seat 1 always, seat 2 once a partner has joined a co-op siege. The properties below (`champion`,
     * `championHex`, `gold`, `armed`, `abilityCd`) are "yours": those of the seat in `$actor` (1 unless an action by seat 2 is being
     * played or a view built for them), so the rules need no second copy. This array holds the other seats' (and the live seat's as of
     * the last `seats()` call): read it through `seats()`.
     *
     * @var array<int, array{champion: string, hex: ?string, gold: int, armed: bool, cd: int}>
     */
    public array $seatData = [];

    /** Whose numbers the live properties are. */
    public int $actor = 1;

    public string $champion;

    public ?string $championHex = null;

    public int $gold = 0;

    public int $wave = 0;

    public int $lives;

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

    private SiegeMap $map;

    /** The day (`Y-m-d`, UTC) of the daily siege this is, or null for an ordinary one (`Daily`). */
    public ?string $daily = null;

    /** The week (`o-\WW`, UTC) of the weekly siege this is, or null (`Weekly`): played by that week's rules. */
    public ?string $weekly = null;

    /** Players defend together (`GameService::startSiege(coop: true)`): one board and the same lives, a Champion and a purse each; a wave goes when all of them are ready. */
    public bool $coop = false;

    /** How many players have taken a seat (1 alone, up to `siege.json` `coop.max_seats` in a co-op siege). */
    public int $present = 1;

    /** A co-op siege is open until its host begins it: players join, nobody builds, and the board is laid out for the number who came. */
    public bool $open = false;

    /** @var list<int> the seats that are ready for the next wave */
    public array $ready = [];

    /** The Lapse (`GameService::startSiege(lapse: true)`): a co-op siege in which some of the defenders are secretly plants who want the core to fall. */
    public bool $lapse = false;

    /** @var array<int, string> seat => `defender` or `plant`, drawn when the host begins and told only to the seat itself */
    public array $roles = [];

    /** @var array<int, string> the seats that were voted out or left, with the role that gave away (the table is told at once) */
    public array $out = [];

    /** @var array<int, int> seat => the seat they would expel: counted when the wave is sent, and every wave starts afresh */
    public array $ballots = [];

    /** @var array<string, true> structures a plant has jammed: they hold their fire in the next wave */
    public array $jammed = [];

    /** @var list<int> the plants that have already sabotaged since the last wave (each gets one go a wave) */
    public array $sabotaged = [];

    /** @var list<int> defenders the table named by mistake: shown to be innocent, and they stay */
    public array $cleared = [];

    /** @var list<array{wave: int, seat: int, kind: string}> who joined and who left the table, and when: told to everyone, like the rest of the table's log */
    public array $notes = [];

    /** @var array<int, int> victim seat => gold a plant skimmed from them since the last wave: told only to the victim */
    public array $skims = [];

    /** @var array<string, string> who each shooter aims at (`siege.json` `targeting`), by its tile; `champion` for the Champion; a missing one is the default, `first` */
    public array $targets = [];

    /** @var array<string, int> the damage each kind of shooter has dealt over the siege (`champion`, `tower`, `mortar`...), for the result page */
    public array $credit = [];

    /** @var list<array{wave: int, kills: int, leaked: int, lives_lost: int, mutator: ?string, jammed?: list<string>, expelled?: ?array{seat: int, role: string, cleared?: bool}}> how every wave went (the last two are a Lapse's) */
    public array $history = [];

    /** @param  bool  $endless  no last wave: it goes on until the core falls, and the waves held are the score */
    public function __construct(public readonly int $seed, string $champion, private readonly UnitRegistry $units, private readonly SiegeRules $rules, public bool $endless = false)
    {
        $rules->champion($champion);
        $this->map = new SiegeMap($rules->radius());
        $this->lives = (int) $rules->d['lives'];
        $this->champion = $champion;
        $this->gold = (int) $rules->d['gold'];
        $this->flush();
    }

    /** Write the live numbers back into `seatData`. */
    private function flush(): void
    {
        $this->seatData[$this->actor] = ['champion' => $this->champion, 'hex' => $this->championHex, 'gold' => $this->gold, 'armed' => $this->armed, 'cd' => $this->abilityCd];
    }

    /** Make the live numbers those of `$actor`. */
    private function load(): void
    {
        $d = $this->seatData[$this->actor];
        [$this->champion, $this->championHex, $this->gold, $this->armed, $this->abilityCd] = [$d['champion'], $d['hex'], $d['gold'], $d['armed'], $d['cd']];
    }

    /** Whose numbers the live properties hold (a seat that has not joined is the host's). */
    public function actAs(int $seat): void
    {
        $this->flush();
        $this->actor = isset($this->seatData[$seat]) ? $seat : 1;
        $this->load();
    }

    /** @return array<int, array{champion: string, hex: ?string, gold: int, armed: bool, cd: int}> every defender's numbers, current */
    public function seats(): array
    {
        $this->flush();

        return $this->seatData;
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
        return $this->lives <= 0 || (! $this->endless && $this->wave >= $this->totalWaves()) || $this->plantsWin() || $this->plantsCaught();
    }

    public function turnNumber(): int
    {
        return $this->wave;
    }

    public function winnerSeat(): ?int
    {
        return $this->winningSeats()[0] ?? null;
    }

    /** Waves held so far: the score. */
    public function held(): int
    {
        return $this->lives > 0 ? $this->wave : max(0, $this->wave - 1);
    }

    /** @return array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>} */
    public function nextWave(): array
    {
        return $this->crowded((new Waves($this->units, $this->rules))->wave($this->seed, $this->wave + 1));
    }

    /** @return ?array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>} the wave after the next, for a look ahead; null when the next is the last */
    public function waveAfter(): ?array
    {
        return $this->wave + 2 > $this->totalWaves() ? null : $this->crowded((new Waves($this->units, $this->rules))->wave($this->seed, $this->wave + 2));
    }

    /**
     * A bigger siege meets tougher waves: every enemy's Health grows with the defenders beyond two.
     *
     * @param  array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>}  $wave
     * @return array{lanes: list<int>, mutator: ?string, enemies: list<array<string, mixed>>}
     */
    private function crowded(array $wave): array
    {
        $pct = $this->crowdPct();
        if ($pct !== 100) {
            $wave['enemies'] = array_map(fn (array $en) => [...$en, 'hp' => max(1, intdiv($en['hp'] * $pct, 100))], $wave['enemies']);
        }

        return $wave;
    }

    /** The most defenders a co-op siege seats. */
    public function maxSeats(): int
    {
        return (int) ($this->rules->d[$this->lapse ? 'lapse' : 'coop']['max_seats'] ?? 2);
    }

    /** Whether another defender may still take a seat: while the siege is open, or (as before it had a lobby) while the second seat is empty. */
    public function hasRoom(): bool
    {
        return $this->coop && $this->present < $this->maxSeats() && ($this->open || $this->present < 2);
    }

    /** A defender takes the next seat of a co-op siege and gets that number back. */
    public function join(string $champion = ''): int
    {
        if (! $this->hasRoom()) {
            throw new RuleViolation('There is no seat to take.');
        }
        $this->flush();
        $champion = $champion === '' ? $this->seatData[1]['champion'] : $champion;
        $this->rules->champion($champion);
        $seat = ++$this->present;
        $this->notes[] = ['wave' => $this->wave, 'seat' => $seat, 'kind' => 'joined'];
        $this->ready = [];
        // each defender has their own Champion and purse: the starting gold, and a wave's bonus for every wave already held
        $this->seatData[$seat] = ['champion' => $champion, 'hex' => null, 'gold' => (int) $this->rules->d['gold'] + $this->wave * (int) $this->rules->d['wave_bonus'], 'armed' => false, 'cd' => 0];

        return $seat;
    }

    /** The host closes the lobby: the board is laid out for the defenders who came (more of them, a bigger board) and the siege can begin. */
    private function begin(int $seat): array
    {
        if ($seat !== 1) {
            throw new RuleViolation('Only the host can begin the siege.');
        }
        if (! $this->open) {
            throw new RuleViolation('The siege has begun.');
        }
        $min = $this->lapse ? (int) $this->rules->d['lapse']['min_seats'] : 1;
        if ($this->present < $min) {
            throw new RuleViolation("The Lapse needs at least {$min} defenders.");
        }
        $this->open = false;
        if ($this->lapse) {
            $this->drawRoles();
        }
        $radius = $this->rules->radiusFor(count($this->activeSeats()));
        if ($radius !== $this->map->radius) {
            $this->map = new SiegeMap($radius);
        }

        return [new Event('begun', ['defenders' => $this->present, 'radius' => $radius])];
    }

    /** Deal the plants: a few of the defenders, drawn at random, told only to themselves. */
    private function drawRoles(): void
    {
        $seats = range(1, $this->present);
        for ($i = count($seats) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$seats[$i], $seats[$j]] = [$seats[$j], $seats[$i]];
        }
        $plants = (int) ($this->rules->d['lapse']['plants'][$this->present] ?? 1);
        foreach ($seats as $i => $seat) {
            $this->roles[$seat] = $i < $plants ? 'plant' : 'defender';
        }
        ksort($this->roles);
    }

    /** @return list<int> the seats still at the table: not voted out and not gone */
    public function activeSeats(): array
    {
        return array_values(array_filter(range(1, $this->present), fn (int $seat) => ! isset($this->out[$seat])));
    }

    /** @return list<int> the seats of one role that are still at the table */
    private function activeWith(string $role): array
    {
        return array_values(array_filter($this->activeSeats(), fn (int $seat) => ($this->roles[$seat] ?? 'defender') === $role));
    }

    /** The plants win once they are as many as the defenders left. */
    public function plantsWin(): bool
    {
        return $this->lapse && $this->roles !== [] && count($this->activeWith('plant')) > count($this->activeWith('defender'));
    }

    /** Every plant is out and the rules say that ends it (`lapse.win_when_plants_caught`, off by default): the defenders win. */
    public function plantsCaught(): bool
    {
        return $this->lapse && $this->roles !== [] && (bool) ($this->rules->d['lapse']['win_when_plants_caught'] ?? false) && $this->activeWith('plant') === [];
    }

    /** How many waves there are to hold: a Lapse is shorter, since a table that talks takes longer over each one. */
    public function totalWaves(): int
    {
        return $this->lapse ? min($this->rules->waves(), (int) ($this->rules->d['lapse']['waves'] ?? $this->rules->waves())) : $this->rules->waves();
    }

    /** @return ?string who won, `defenders` or `plants`, once it is over (a Lapse only) */
    public function side(): ?string
    {
        if (! $this->lapse || ! $this->isFinished()) {
            return null;
        }

        return $this->lives > 0 && ! $this->plantsWin() ? 'defenders' : 'plants';
    }

    /** @return list<int> the seats that won, once it is over: the winning side in a Lapse, everyone when the core held */
    public function winningSeats(): array
    {
        if (! $this->isFinished()) {
            return [];
        }
        if ($this->lapse) {
            $side = $this->side() === 'plants' ? 'plant' : 'defender';

            return array_values(array_filter(range(1, $this->present), fn (int $seat) => ($this->roles[$seat] ?? 'defender') === $side));
        }

        return $this->lives > 0 ? range(1, $this->present) : [];
    }

    /** The host takes a defender who has gone quiet off a plain co-op siege, so the rest are not held up for ever (a Lapse votes instead). @return list<Event> */
    private function remove(int $seat, int $target): array
    {
        if ($seat !== 1 || $this->lapse || ! $this->coop) {
            throw new RuleViolation('There is nothing to do that with.');
        }
        if ($target === 1 || ! in_array($target, $this->activeSeats(), true)) {
            throw new RuleViolation('Pick another defender at the table.');
        }
        $this->leave($target);
        $this->notes[] = ['wave' => $this->wave, 'seat' => $target, 'kind' => 'removed'];

        return [new Event('left', ['seat' => $target])];
    }

    /** Name the seat you would expel when the wave is sent (0 takes the vote back). @return list<Event> */
    private function vote(int $seat, int $target): array
    {
        $this->needLapse();
        if ($target === 0) {
            unset($this->ballots[$seat]);
        } elseif ($target === $seat || ! in_array($target, $this->activeSeats(), true) || in_array($target, $this->cleared, true)) {
            throw new RuleViolation('Vote for another defender at the table (one already cleared cannot be named again).');
        } else {
            $this->ballots[$seat] = $target;
        }

        return [new Event('voted', [])];
    }

    /** A plant holds a tower's fire for the next wave. @return list<Event> */
    private function jam(int $seat, Hex $hex): array
    {
        $this->plantsOnly($seat);
        $s = $this->structures[$hex->key()] ?? null;
        if ($s === null || ! in_array($s['kind'], ['post', ...array_keys(array_filter($this->rules->d['structures'], fn (array $x) => isset($x['levels'][0]['every'])))], true)) {
            throw new RuleViolation('Only a tower that shoots can be jammed.');
        }
        $this->jammed[$hex->key()] = true;
        $this->sabotaged[] = $seat;

        return [new Event('noted', [])];
    }

    /** A plant takes gold from another defender's purse. @return list<Event> */
    private function skim(int $seat, int $victim): array
    {
        $this->plantsOnly($seat);
        if ($victim === $seat || ! in_array($victim, $this->activeSeats(), true)) {
            throw new RuleViolation('Pick another defender at the table.');
        }
        $this->flush();
        $took = min((int) $this->rules->d['lapse']['skim_gold'], $this->seatData[$victim]['gold']);
        $this->seatData[$victim]['gold'] -= $took;
        $this->seatData[$seat]['gold'] += $took;
        $this->load();
        $this->skims[$victim] = ($this->skims[$victim] ?? 0) + $took;
        $this->sabotaged[] = $seat;

        return [new Event('noted', [])];
    }

    private function needLapse(): void
    {
        if (! $this->lapse || $this->open) {
            throw new RuleViolation('There is nothing to do that with.');
        }
    }

    private function plantsOnly(int $seat): void
    {
        $this->needLapse();
        if (($this->roles[$seat] ?? null) !== 'plant') {
            throw new RuleViolation('There is nothing to do that with.');
        }
        if (in_array($seat, $this->sabotaged, true)) {
            throw new RuleViolation('You have done enough for one wave.');
        }
    }

    /**
     * The wave is sent: whoever more than half the table named is voted out (the role they had is told to everyone).
     *
     * @return ?array{seat: int, role: string}
     */
    private function expel(): ?array
    {
        $active = $this->activeSeats();
        $counts = array_count_values(array_filter($this->ballots, fn (int $by) => in_array($by, $active, true), ARRAY_FILTER_USE_KEY));
        $this->ballots = [];
        arsort($counts);
        $target = (int) (array_key_first($counts) ?? 0);
        if ($target === 0 || count($active) >= $counts[$target] * 2) {
            return null;
        }
        if (($this->roles[$target] ?? 'defender') === 'defender') {
            // a wrong vote costs the table a reprieve, not a defender: they are cleared and stay (and cannot be named again)
            $this->cleared[] = $target;

            return ['seat' => $target, 'role' => 'defender', 'cleared' => true];
        }

        return $this->leave($target);
    }

    /** A defender goes: voted out, or left. Their Champion comes off the board; what they built keeps shooting. @return array{seat: int, role: string} */
    private function leave(int $seat): array
    {
        $role = $this->roles[$seat] ?? 'defender';
        $this->out[$seat] = $role;
        $this->flush();
        $this->seatData[$seat]['hex'] = null;
        $this->seatData[$seat]['armed'] = false;
        $this->load();
        $this->ballots = array_filter($this->ballots, fn (int $for, int $by) => $by !== $seat && $for !== $seat, ARRAY_FILTER_USE_BOTH);
        $this->ready = array_values(array_diff($this->ready, [$seat]));

        return ['seat' => $seat, 'role' => $role];
    }

    /** The key a shooter's aim is kept under: a tile, or `champion` / `champion2` / `champion3`... for each defender's Champion. */
    public function championKey(int $seat): string
    {
        return $seat === 1 ? 'champion' : "champion{$seat}";
    }

    /** What the enemy's Health is multiplied by (percent): a wave meets more Champions, so a bigger siege is a harder one. */
    private function crowdPct(): int
    {
        $each = $this->lapse ? ($this->rules->d['lapse']['extra_hp_pct'] ?? $this->rules->d['coop']['extra_hp_pct'] ?? 0) : ($this->rules->d['coop']['extra_hp_pct'] ?? 0);

        if (is_array($each)) {
            // a table of its own for each size: the total, in percent, that the enemy's Health is raised by
            return 100 + (int) ($each[$this->present] ?? end($each));
        }

        return 100 + max(0, $this->present - 2) * (int) $each;
    }

    private function mine(int $seat): bool
    {
        if (isset($this->out[$seat])) {
            return false;
        }

        return $seat === 1 || ($this->coop && $seat >= 2 && $seat <= $this->present);
    }

    public function act(int $seat, array $action): array
    {
        if (! $this->mine($seat)) {
            throw new RuleViolation('This is not your siege.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('The siege is over.');
        }
        if ($this->open && ($action['type'] ?? null) !== 'begin') {
            throw new RuleViolation('The host has not begun the siege yet.');
        }

        if (in_array($action['type'] ?? null, ['build', 'build_wall', 'sell_wall', 'upgrade', 'upgrade_wall', 'repair', 'repair_all', 'sell', 'place', 'arm_ability'], true)) {
            $this->ready = [];   // the plan changed: a partner's ready no longer stands
        }

        $this->actAs($seat);
        try {
            return $this->play($seat, $action);
        } finally {
            $this->actAs(1);
        }
    }

    /** @return list<Event> */
    private function play(int $seat, array $action): array
    {
        return match ($action['type'] ?? null) {
            'build' => $this->build((string) ($action['kind'] ?? ''), $this->hex($action)),
            'build_wall' => $this->buildWall($this->hex($action), $this->hex($action, 'to')),
            'sell_wall' => $this->sellWall($this->hex($action), $this->hex($action, 'to')),
            'upgrade_wall' => $this->upgradeWall($this->hex($action), $this->hex($action, 'to')),
            'repair' => $this->repair(isset($action['to']) ? Board::edgeKey($this->hex($action), $this->hex($action, 'to')) : $this->hex($action)->key()),
            'repair_all' => $this->repairAll(),
            'upgrade' => $this->upgrade($this->hex($action)),
            'sell' => $this->sell($this->hex($action)),
            'place' => $this->place($this->hex($action)),
            'pick_boon' => $this->pickBoon((string) ($action['boon'] ?? '')),
            'skip_boon' => $this->skipBoon(),
            'arm_ability' => $this->armAbility(),
            'set_target' => $this->setTarget($this->hex($action), (string) ($action['mode'] ?? '')),
            'start_wave' => $this->ready($seat),
            'begin' => $this->begin($seat),
            'vote' => $this->vote($seat, (int) ($action['seat'] ?? 0)),
            'remove' => $this->remove($seat, (int) ($action['seat'] ?? 0)),
            'jam' => $this->jam($seat, $this->hex($action)),
            'skim' => $this->skim($seat, (int) ($action['seat'] ?? 0)),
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
        if ($this->lapse && ! $this->open) {
            // one defender leaving the table does not end it for the rest
            $this->leave($seat);
            $this->notes[] = ['wave' => $this->wave, 'seat' => $seat, 'kind' => 'left'];

            return [new Event('left', ['seat' => $seat])];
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
        $this->structures[$hex->key()] = ['kind' => $kind, 'level' => 1, 'spent' => $cost, 'owner' => $this->actor];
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
        if (isset($this->rubble[$edge])) {
            throw new RuleViolation('Rubble lies there: it can be built on again in '.$this->rubble[$edge].' wave'.($this->rubble[$edge] === 1 ? '' : 's').'.');
        }
        if (count($this->barricades) >= $this->maxBarricades()) {
            throw new RuleViolation("You can only keep {$this->maxBarricades()} barricades standing.");
        }
        $cost = (int) $this->rules->level('barricade', 1)['cost'];
        $this->pay($cost);
        $this->barricades[$edge] = ['spent' => $cost, 'level' => 1];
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
        unset($this->barricades[$edge], $this->wear[$edge]);
        $refund = $this->refund($s['spent']);
        $this->gold += $refund;

        return [new Event('sold', ['kind' => 'barricade', 'hex' => $a->key(), 'to' => $b->key(), 'gold' => $refund])];
    }

    /** The Health a structure (by tile) or a barricade (by edge) has at full. */
    public function maxHp(string $key, bool $edge = false): int
    {
        if ($edge) {
            return (int) ($this->rules->level('barricade', $this->barricades[$key]['level'] ?? 1)['hp'] ?? 80);
        }
        $s = $this->structures[$key] ?? null;

        return $s === null ? 0 : (int) ($this->rules->level($s['kind'], $s['level'])['hp'] ?? 0);
    }

    /** The Health a structure or barricade has now. */
    public function hpOf(string $key, bool $edge = false): int
    {
        return max(0, $this->maxHp($key, $edge) - ($this->wear[$key] ?? 0));
    }

    /** @return list<Event> reinforce a barricade: a stronger wall, mended in the bargain */
    private function upgradeWall(Hex $a, Hex $b): array
    {
        $edge = Board::edgeKey($a, $b);
        $w = $this->barricades[$edge] ?? throw new RuleViolation('There is no barricade there.');
        $level = (int) ($w['level'] ?? 1);
        if ($level >= $this->rules->maxLevel('barricade')) {
            throw new RuleViolation('It is as strong as a wall gets.');
        }
        $cost = (int) $this->rules->level('barricade', $level + 1)['cost'];
        $this->pay($cost);
        $this->barricades[$edge] = ['spent' => $w['spent'] + $cost, 'level' => $level + 1];
        unset($this->wear[$edge]);

        return [new Event('upgraded', ['kind' => 'barricade', 'hex' => $a->key(), 'to' => $b->key(), 'level' => $level + 1])];
    }

    /** What mending the damage on one structure or barricade costs. */
    public function repairCost(string $key): int
    {
        $lost = $this->wear[$key] ?? 0;

        return $lost <= 0 ? 0 : max(1, (int) ceil($lost * (float) ($this->rules->d['pathing']['repair_gold_per_hp'] ?? 0.08)));
    }

    /** @return list<Event> */
    private function repair(string $key): array
    {
        $cost = $this->repairCost($key);
        if ($cost === 0) {
            throw new RuleViolation('Nothing there needs mending.');
        }
        $this->pay($cost);
        unset($this->wear[$key]);

        return [new Event('repaired', ['key' => $key, 'gold' => $cost])];
    }

    /** @return list<Event> mend everything, as far as the purse goes, the most worn first */
    private function repairAll(): array
    {
        $keys = array_keys($this->wear);
        usort($keys, fn (string $x, string $y) => $this->wear[$y] <=> $this->wear[$x]);
        $out = [];
        foreach ($keys as $key) {
            $cost = $this->repairCost($key);
            if ($cost > 0 && $this->gold >= $cost) {
                array_push($out, ...$this->repair($key));
            }
        }
        if ($out === []) {
            throw new RuleViolation('Nothing to mend, or nothing you can afford to.');
        }

        return $out;
    }

    /**
     * What the enemy can break, with the Health it has: the structures and barricades as worn, and each Champion (who holds the
     * line for the wave but is never lost).
     *
     * @return array{structs: array<string, int>, walls: array<string, int>, max: array<string, int>, rubble: array<string, int>, moat: list<string>, deaths: array<string, int>, wave: int}
     */
    public function world(): array
    {
        $structs = $walls = $max = $moat = [];
        foreach ($this->structures as $key => $s) {
            if ($s['kind'] === 'moat') {
                $moat[] = (string) $key;
            } elseif ($s['kind'] !== 'mine') {
                $structs[$key] = max(1, $this->hpOf((string) $key));
                $max[$key] = $this->maxHp((string) $key);
            }
        }
        foreach ($this->seats() as $d) {
            if ($d['hex'] !== null) {
                $structs[$d['hex']] = (int) ($this->rules->d['pathing']['champion_hp'] ?? 300);
                $max[$d['hex']] = $structs[$d['hex']];
            }
        }
        foreach ($this->barricades as $edge => $_) {
            $walls[$edge] = max(1, $this->hpOf((string) $edge, true));
            $max[$edge] = $this->maxHp((string) $edge, true);
        }

        return ['structs' => $structs, 'walls' => $walls, 'max' => $max, 'rubble' => $this->rubble, 'moat' => $moat, 'deaths' => $this->deaths, 'wave' => $this->wave + 1];
    }

    /**
     * How the enemy will come at the next wave, as things stand (the same fields `WaveSim` starts from): for each lane and kind of walker the route, the
     * first wall or tower it would have to break (the breach to expect) and what the way costs; and, per kind, how far every tile is from the core.
     *
     * @param  ?list<int>  $lanes  the lanes to trace (the wave's own by default)
     * @param  ?list<string>  $only  the kinds to trace (those in the wave by default)
     * @return array{routes: list<array{lane: int, kind: string, path: list<string>, breach: ?array{key: string, type: string}, cost: float}>, flow: array<string, array<string, float>>}
     */
    public function forecast(?array $lanes = null, ?array $only = null): array
    {
        $cfg = $this->rules->d['pathing'] ?? null;
        if ($cfg === null) {
            return ['routes' => [], 'flow' => []];
        }
        $w = $this->world();
        $wave = $this->nextWave();
        $profiles = Pathing::profiles($wave['enemies'], $cfg);
        $kinds = $only ?? array_values(array_unique(array_map(fn (array $e) => $e['kind'], $wave['enemies'])));
        $kinds = $kinds === [] ? ['walk'] : $kinds;
        $hard = array_diff_key($this->blocked(), $w['structs']);
        $fire = Pathing::fire($this->map, array_values(array_filter($this->defenders(), fn (array $d) => $d['champion'] || isset($w['structs'][$d['hex']]))));
        $slow = array_fill_keys([...array_keys($w['rubble']), ...$w['moat']], true);
        $routes = [];
        $flow = [];
        $spawns = $this->map->spawns();
        foreach ($kinds as $kind) {
            $fly = $kind === 'fly';
            $f = $fly ? ['dist' => $this->map->distances([]), 'extra' => []] : Pathing::field($this->map, $cfg, Pathing::base($kind), false, $w['wave'], $hard, $w['structs'], $w['walls'], $fire, $slow, $w['deaths'], $profiles[Pathing::base($kind)]);
            $flow[$kind] = array_map(fn ($d) => round((float) $d, 1), $f['dist']);
            foreach ($lanes ?? $wave['lanes'] as $lane) {
                $at = $spawns[$lane];
                $path = [$at->key()];
                $breach = null;
                for ($i = 0; $i < 200 && ! $at->equals(SiegeMap::core()); $i++) {
                    $next = $this->map->next($at, $f['dist'], [], $f['extra']);
                    if ($next === null) {
                        break;
                    }
                    if (! $fly && $breach === null) {
                        $edge = Board::edgeKey($at, $next);
                        $breach = isset($w['walls'][$edge]) ? ['key' => $edge, 'type' => 'edge'] : (isset($w['structs'][$next->key()]) ? ['key' => $next->key(), 'type' => 'tile'] : null);
                    }
                    $at = $next;
                    $path[] = $at->key();
                }
                $routes[] = ['lane' => $lane, 'kind' => $kind, 'path' => $path, 'breach' => $breach, 'cost' => round((float) ($f['dist'][$spawns[$lane]->key()] ?? 0), 1)];
            }
        }

        return ['routes' => $routes, 'flow' => $flow];
    }

    /**
     * What the next wave brings that you should know about before it comes: a Tunneler's surfacing tile, Siege Towers that will bridge a wall,
     * Catapults and what they will shell.
     *
     * @param  array{enemies: list<array<string, mixed>>}  $wave
     * @return list<array{kind: string, count: int, tile: ?string, seconds: ?int}>
     */
    public function specialWarnings(array $wave): array
    {
        $cfg = $this->rules->d['pathing'] ?? [];
        $count = array_count_values(array_column($wave['enemies'], 'kind'));
        $w = $this->world();
        $out = [];
        if (isset($count['tunnel'])) {
            $tile = Pathing::emerge($this->map, array_keys($w['structs']), array_diff_key($this->blocked(), $w['structs']));
            $out[] = ['kind' => 'tunnel', 'count' => $count['tunnel'], 'tile' => $tile?->key(), 'seconds' => (int) round(((int) ($cfg['tunnel_ticks'] ?? 60)) / 10)];
        }
        if (isset($count['ladder'])) {
            $out[] = ['kind' => 'ladder', 'count' => $count['ladder'], 'tile' => null, 'seconds' => (int) round(((int) ($cfg['bridge_ticks'] ?? 80)) / 10)];
        }
        if (isset($count['artillery'])) {
            $towers = array_keys(array_diff_key($w['structs'], array_flip(array_filter(array_column($this->seats(), 'hex')))));
            $out[] = ['kind' => 'artillery', 'count' => $count['artillery'], 'tile' => Pathing::cluster($towers, SiegeMap::core(), (int) ($cfg['artillery_range'] ?? 3)), 'seconds' => null];
        }

        return $out;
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
        $this->payAll((int) ($effects['gold_now'] ?? 0));
        $this->lives = min((int) $this->rules->d['lives'], $this->lives + (int) ($effects['lives_now'] ?? 0));

        return [new Event('boon', ['boon' => $id])];
    }

    /** Gold into every defender's purse. */
    private function payAll(int $gold): void
    {
        $this->flush();
        foreach (array_keys($this->seatData) as $seat) {
            $this->seatData[$seat]['gold'] += $gold;
        }
        $this->load();
    }

    /** @return list<Event> */
    private function skipBoon(): array
    {
        if ($this->offer === null) {
            throw new RuleViolation('Nothing is on offer.');
        }
        $this->offer = null;
        $this->payAll((int) ($this->rules->d['boon_skip_gold'] ?? 0));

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
        $this->structures[$hex->key()] = [...$s, 'level' => $s['level'] + 1, 'spent' => $s['spent'] + $cost];
        unset($this->wear[$hex->key()]);

        return [new Event('upgraded', ['kind' => $s['kind'], 'hex' => $hex->key(), 'level' => $s['level'] + 1])];
    }

    /** @return list<Event> */
    private function sell(Hex $hex): array
    {
        $s = $this->structures[$hex->key()] ?? throw new RuleViolation('There is nothing there to sell.');
        unset($this->structures[$hex->key()], $this->targets[$hex->key()], $this->wear[$hex->key()]);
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
        $key = $isChampion ? $this->championKey($this->actor) : $hex->key();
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

    /** @return list<Event> alone, the wave goes at once; with others, when all are ready (any other change takes the readiness back) */
    private function ready(int $seat): array
    {
        if (! $this->coop || count($this->activeSeats()) < 2) {
            return $this->startWave();
        }
        if ($this->offer !== null) {
            throw new RuleViolation('Choose a boon first (or leave them).');
        }
        if (! in_array($seat, $this->ready, true)) {
            $this->ready[] = $seat;
        }
        if (count(array_intersect($this->ready, $this->activeSeats())) < count($this->activeSeats())) {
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
        $this->skims = [];
        $expelled = $this->lapse ? $this->expel() : null;
        if ($expelled !== null && $expelled['role'] === 'plant') {
            // the table got one: every defender still here is paid for it
            $this->flush();
            foreach ($this->activeWith('defender') as $seat) {
                $this->seatData[$seat]['gold'] += (int) $this->rules->d['lapse']['expel_bonus'];
            }
            $this->load();
        }
        if ($this->isFinished()) {
            // the table has voted out too many of its own: the plants have won before the wave comes
            return [new Event('expelled', $expelled ?? [])];
        }
        $n = $this->wave + 1;
        $wave = $this->nextWave();
        $mines = [];
        foreach ($this->structures as $key => $s) {
            if ($s['kind'] === 'mine') {
                $mines[$key] = $this->pct((int) $this->rules->level('mine', $s['level'])['damage'], $this->boon('mine_damage_pct'));
            }
        }
        $this->actAs(1);
        $seatNow = $this->seats();
        $before = ['lives' => $this->lives, 'gold' => $seatNow[1]['gold'], 'golds' => array_map(fn (array $d) => $d['gold'], $seatNow)];
        $slow = $this->boon('enemy_slow_pct');
        $enemies = $slow === 0 ? $wave['enemies'] : array_map(fn (array $en) => [...$en, 'move' => $this->pct($en['move'], $slow)], $wave['enemies']);
        $world = $this->world();
        $jammed = array_keys($this->jammed);
        $shooters = array_values(array_filter($this->defenders(), fn (array $d) => ! isset($this->jammed[$d['hex']])));
        $this->jammed = [];
        $this->sabotaged = [];
        $r = WaveSim::run($this->map, $this->blocked(), $shooters, $mines, $enemies, (int) $this->rules->d['spawn_every'], $this->reaped, $this->edges(), $this->rules->d, null, $world);
        // what fell, as it stood (the page draws it standing until the tick it falls)
        $fallen = [];
        foreach ($r['destroyed'] as [$at, $key, $type]) {
            $kind = $type === 'edge' ? 'barricade' : ($this->structures[$key]['kind'] ?? null);
            if ($kind !== null) {
                $fallen[] = [$at, $key, $kind, (int) (($type === 'edge' ? $this->barricades[$key]['level'] ?? 1 : $this->structures[$key]['level']))];
            }
        }
        // an ability that went off rests; the others count a wave down
        $fired = array_column($r['abilities'], 3);
        foreach ($seatNow as $seat => $d) {
            if ($d['hex'] !== null && in_array($d['hex'], $fired, true)) {
                $this->seatData[$seat]['armed'] = false;
                $this->seatData[$seat]['cd'] = (int) $this->rules->champion($d['champion'])['ability']['cooldown'];
            } elseif ($d['cd'] > 0) {
                $this->seatData[$seat]['cd']--;
            }
        }
        $this->load();
        // what the enemy broke down stays broken (rubble: it cannot be built on for a while, and a tile is slow to cross); what it only wore down stays worn until it is mended
        $rubbleWaves = (int) ($this->rules->d['pathing']['rubble_waves'] ?? 2);
        $this->rubble = array_filter(array_map(fn (int $n) => $n - 1, $this->rubble), fn (int $n) => $n > 0);
        foreach ($r['wrecked'] as $key) {
            unset($this->barricades[$key], $this->wear[$key]);
            $this->rubble[$key] = $rubbleWaves;
        }
        $champTiles = array_column($this->seats(), 'hex');
        foreach ($r['destroyed'] as [, $key, $type]) {
            if ($type === 'tile' && ! in_array($key, $champTiles, true) && isset($this->structures[$key])) {
                unset($this->structures[$key], $this->targets[$key], $this->wear[$key]);
                $this->rubble[$key] = $rubbleWaves;
            }
        }
        foreach ([...array_keys($this->structures), ...array_keys($this->barricades)] as $key) {
            $key = (string) $key;
            $edge = isset($this->barricades[$key]);
            $left = $r['wear'][$edge ? 'walls' : 'structs'][$key] ?? null;
            if ($left !== null && ($max = $this->maxHp($key, $edge)) > $left) {
                $this->wear[$key] = $max - $left;
            }
        }
        $heat = (float) ($this->rules->d['pathing']['death_keep_pct'] ?? 75) / 100;
        $this->deaths = array_filter(array_map(fn (int $n) => (int) floor($n * $heat), $this->deaths), fn (int $n) => $n > 0);
        foreach ($r['deaths'] as $key => $fell) {
            $this->deaths[$key] = ($this->deaths[$key] ?? 0) + $fell;
        }
        $income = array_fill_keys(array_keys($seatNow), 0);   // each defender's Depots pay into their own purse
        foreach ($this->structures as $s) {
            if ($s['kind'] === 'depot') {
                $owner = isset($income[$s['owner'] ?? 1]) ? ($s['owner'] ?? 1) : 1;
                $income[$owner] += (int) $this->rules->level('depot', $s['level'])['income'];
            }
        }
        $lifeBack = intdiv($r['reaped'], 10) - intdiv($this->reaped, 10);
        $this->reaped = $r['reaped'];
        $this->lives = max(0, min((int) $this->rules->d['lives'], $this->lives - $r['lives_lost'] + $lifeBack));
        $this->kills += $r['kills'];
        foreach ($r['credit'] as $hex => $dealt) {
            $label = in_array($hex, array_column($this->seats(), 'hex'), true) ? 'champion' : ($this->structures[$hex]['kind'] ?? 'tower');
            $this->credit[$label] = ($this->credit[$label] ?? 0) + $dealt;
        }
        $this->history[] = ['wave' => $n, 'kills' => $r['kills'], 'leaked' => $r['leaked'], 'lives_lost' => $r['lives_lost'], 'mutator' => $wave['mutator'], 'jammed' => $jammed, 'expelled' => $expelled];
        $this->wave = $n;
        $this->maybeOffer($n);
        $held = $this->lives > 0;
        // the bounty is shared between the defenders, the wave's bonus and a Depot's income are each one's own
        $seats = $this->lapse ? $this->activeSeats() : array_keys($seatNow);
        // the walls cost to keep up: a gold for every few barricades standing (the siege splits it between the defenders)
        $upkeepEvery = (int) ($this->rules->d['pathing']['upkeep_every'] ?? 0);
        $upkeep = $upkeepEvery > 0 ? (int) ceil(intdiv(count($this->barricades) + count($r['wrecked']), $upkeepEvery) / count($seats)) : 0;
        $earned = array_fill_keys(array_keys($seatNow), 0);
        foreach ($seats as $i => $seat) {
            $share = intdiv($r['bounty'], count($seats)) + ($i === 0 ? $r['bounty'] % count($seats) : 0);
            $earned[$seat] = $share + ($held ? max(0, (int) $this->rules->d['wave_bonus'] + $income[$seat] + $this->boon('income') - $upkeep) : 0);
            $this->seatData[$seat]['gold'] += $earned[$seat];
        }
        $this->load();
        $this->last = [...$r, 'wave' => $n, 'before' => $before, 'earned' => $earned[1], 'earned_by' => $earned, 'income' => $held ? $income[1] : 0, 'income_by' => $held ? $income : null, 'life_back' => $lifeBack, 'jammed' => $jammed, 'expelled' => $expelled, 'lanes' => $wave['lanes'], 'mutator' => $wave['mutator'], 'fallen' => $fallen, 'max' => $world['max']];

        return [new Event('wave', ['wave' => $n, 'kills' => $r['kills'], 'leaked' => $r['leaked'], 'lives' => $this->lives, 'gold' => $this->seats()[1]['gold']])];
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
            if (! in_array($s['kind'], ['mine', 'moat'], true)) {
                $out[$key] = true;
            }
        }
        foreach ($this->seats() as $d) {
            if ($d['hex'] !== null) {
                $out[$d['hex']] = true;
            }
        }

        return $out;
    }

    /** @return list<array{hex: string, damage: int, range: int, every: int, perk: ?string, champion: bool}> */
    public function defenders(): array
    {
        $out = [];
        foreach ($this->seats() as $seat => $d) {
            if ($d['hex'] === null) {
                continue;
            }
            $c = $this->rules->champion($d['champion']);
            $out[] = ['hex' => $d['hex'], 'damage' => $this->pct((int) $c['damage'], $this->boon('champion_damage_pct')), 'range' => (int) $c['range'] + $this->boon('champion_range'), 'every' => (int) $c['every'], 'perk' => $c['perk'], 'champion' => true,
                'target' => $this->targets[$this->championKey($seat)] ?? 'first', 'ability' => $d['armed'] && $d['cd'] === 0 ? $c['ability'] : null];
        }
        foreach ($this->structures as $key => $s) {
            if (isset($this->rules->structure($s['kind'])['levels'][0]['every'])) {   // a shooter: a Tower, Frost Tower, Mortar or Arc Tower
                $l = $this->rules->level($s['kind'], $s['level']);
                $out[] = ['hex' => (string) $key, 'damage' => $this->pct((int) $l['damage'], $this->boon('tower_damage_pct')), 'range' => (int) $l['range'] + $this->boon('tower_range'), 'every' => max(1, $this->pct((int) $l['every'], -$this->boon('tower_speed_pct'))), 'perk' => $l['perk'] ?? null, 'champion' => false, 'target' => $this->targets[(string) $key] ?? 'first'];
            } elseif ($s['kind'] === 'post') {
                // the Champion's Post: its Champion's reach, rate and perk, at a share of the damage
                $c = $this->rules->champion($this->seatData[$s['owner'] ?? 1]['champion'] ?? $this->seatData[1]['champion']);
                $out[] = ['hex' => (string) $key, 'damage' => intdiv((int) $c['damage'] * (int) $this->rules->level('post', $s['level'])['pct'], 100), 'range' => (int) $c['range'], 'every' => (int) $c['every'], 'perk' => $c['perk'], 'champion' => false, 'target' => $this->targets[(string) $key] ?? 'first'];
            }
        }

        return $out;
    }

    /** Can every corner still reach the core? */
    public function pathsOpen(): bool
    {
        if (! ($this->rules->d['pathing']['solid_walls'] ?? true)) {
            return true;   // the enemy can break what stands in its way: nothing needs to be left open
        }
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
        if (isset($this->rules->d['pathing'])) {
            $by = [];
            foreach ($this->forecast(range(0, 5), ['walk'])['routes'] as $r) {
                $by[$r['lane']] = $r['path'];
            }

            return $by;
        }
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

    /** May something be built on this tile right now (the bots ask before they try)? */
    public function isFree(Hex $hex): bool
    {
        try {
            $this->assertFree($hex);

            return true;
        } catch (RuleViolation) {
            return false;
        }
    }

    private function assertFree(Hex $hex): void
    {
        if (! $this->map->buildable($hex)) {
            throw new RuleViolation('Nothing can stand there.');
        }
        if (isset($this->rubble[$hex->key()])) {
            throw new RuleViolation('Rubble lies there: it can be built on again in '.$this->rubble[$hex->key()].' wave'.($this->rubble[$hex->key()] === 1 ? '' : 's').'.');
        }
        $keepOut = (int) ($this->rules->d['pathing']['no_build_radius'] ?? 0);
        foreach ($keepOut > 0 ? $this->map->spawns() : [] as $spawn) {
            if ($spawn->distanceTo($hex) <= $keepOut) {
                throw new RuleViolation('Too close to where they come in: nothing can be built there.');
            }
        }
        if (isset($this->structures[$hex->key()]) || $this->championHex === $hex->key() || ($this->seatData[$this->actor === 1 ? 2 : 1]['hex'] ?? null) === $hex->key()) {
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
        $this->flush();

        return [
            'seed' => $this->seed, 'champion' => $this->seats()[1]['champion'], 'wave' => $this->wave, 'lives' => $this->lives, 'gold' => $this->seatData[1]['gold'],
            'endless' => $this->endless, 'armed' => $this->seatData[1]['armed'], 'ability_cd' => $this->seatData[1]['cd'], 'partners' => array_diff_key($this->seatData, [1 => true]), 'boons' => $this->boons, 'offer' => $this->offer, 'reaped' => $this->reaped, 'kills' => $this->kills, 'structures' => $this->structures, 'barricades' => $this->barricades, 'champion_hex' => $this->seatData[1]['hex'], 'last' => $this->last, 'daily' => $this->daily, 'weekly' => $this->weekly, 'coop' => $this->coop, 'present' => $this->present, 'open' => $this->open, 'lapse' => $this->lapse, 'roles' => $this->roles, 'out' => $this->out, 'ballots' => $this->ballots, 'jammed' => $this->jammed, 'sabotaged' => $this->sabotaged, 'skims' => $this->skims, 'notes' => $this->notes, 'cleared' => $this->cleared, 'winners' => $this->winningSeats(), 'radius' => $this->map->radius, 'ready' => $this->ready, 'targets' => $this->targets, 'credit' => $this->credit, 'history' => $this->history, 'wear' => $this->wear, 'rubble' => $this->rubble, 'deaths' => $this->deaths,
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
        $e->open = (bool) ($d['open'] ?? false);
        $e->lapse = (bool) ($d['lapse'] ?? false);
        $e->roles = array_map('strval', array_combine(array_map('intval', array_keys($d['roles'] ?? [])), $d['roles'] ?? []));
        $e->out = array_map('strval', array_combine(array_map('intval', array_keys($d['out'] ?? [])), $d['out'] ?? []));
        $e->ballots = array_map('intval', array_combine(array_map('intval', array_keys($d['ballots'] ?? [])), $d['ballots'] ?? []));
        $e->jammed = $d['jammed'] ?? [];
        $e->sabotaged = $d['sabotaged'] ?? [];
        $e->notes = $d['notes'] ?? [];
        $e->cleared = $d['cleared'] ?? [];
        $e->skims = array_map('intval', array_combine(array_map('intval', array_keys($d['skims'] ?? [])), $d['skims'] ?? []));
        if (isset($d['radius']) && (int) $d['radius'] !== $e->map->radius) {
            $e->map = new SiegeMap((int) $d['radius']);
        }
        $e->ready = $d['ready'] ?? [];
        $e->targets = $d['targets'] ?? [];
        $e->credit = $d['credit'] ?? [];
        $e->history = $d['history'] ?? [];
        $e->wear = $d['wear'] ?? [];
        $e->rubble = $d['rubble'] ?? [];
        $e->deaths = $d['deaths'] ?? [];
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
        $e->flush();
        // a co-op siege saved with one partner (`partner`) or before the partner had their own Champion and purse (they shared the host's, with its gold)
        $partners = $d['partners'] ?? (isset($d['partner']) ? [2 => $d['partner']] : ($e->present === 2 ? [2 => [...$e->seatData[1], 'hex' => null, 'armed' => false, 'cd' => 0, 'gold' => $e->seatData[1]['gold']]] : []));
        foreach ($partners as $seat => $data) {
            $e->seatData[(int) $seat] = $data;
        }
        $e->last = $d['last'] ?? null;

        return $e;
    }
}
