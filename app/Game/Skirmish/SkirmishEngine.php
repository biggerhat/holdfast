<?php

namespace App\Game\Skirmish;

use App\Game\Board\HexMap;
use App\Game\Board\Terrain;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;

/**
 * Skirmish: three Champions a side on a small board, no cards and no dice. On your turn you activate one of your
 * Champions (not the one you used last turn, unless it is the only one left): it may walk up to its Speed, then attack or
 * use its ability (which then rests for a few of your turns). Ending a turn on the Reactor Core heals. Defeat all three
 * enemy Champions; after the round limit, the side with more Champions standing (then more Health) wins.
 */
final class SkirmishEngine implements GameEngine
{
    /** @var list<array{seat: int, id: string, hp: int, max: int, hex: ?string, cd: int, rooted: bool, name?: string, stats?: array<string, mixed>, member?: int}> */
    public array $pieces = [];

    public int $active = 1;

    public int $round = 1;

    /** @var ?array{piece: int, moved: bool} the Champion acting this turn, once one has */
    public ?array $activation = null;

    /** @var array<int, ?int> seat => the piece it used last turn */
    public array $lastUsed = [1 => null, 2 => null];

    public ?int $winner = null;

    public bool $over = false;

    /** Overrides the rules' round limit (an Expedition fight has none: null keeps the rules'). */
    public ?int $roundLimit = null;

    /** Whether the core overloads late on, and heals whoever ends a turn on it (an Expedition fight turns both off: with bigger parties moving one at a time, the overload wore everyone down and a ranged enemy on the core could not be shifted). */
    public bool $overload = true;

    /** The seat that wins when the round limit comes and it still stands (an Expedition: the enemy withdraws); null to count. */
    public ?int $timeWinner = null;

    /** @var list<array<string, mixed>> what happened lately, newest last */
    public array $log = [];

    private readonly HexMap $map;

    public function __construct(private readonly SkirmishRules $rules)
    {
        $this->map = new HexMap(HexGrid::hexagon((int) $rules->d['radius']));
        foreach ($rules->d['terrain'] as $key => $t) {
            $this->map->setTerrain(Hex::fromKey($key), Terrain::from($t));
        }
        foreach ($rules->d['walls'] as $w) {
            [$a, $b] = explode('|', $w);
            $this->map->addWall(Hex::fromKey($a), Hex::fromKey($b));
        }
    }

    /** @param  array<int, list<string>>  $teams  seat => three Champion ids */
    public static function start(array $teams, ?SkirmishRules $rules = null): self
    {
        $rules ??= SkirmishRules::default();
        $e = new self($rules);
        foreach ([1, 2] as $seat) {
            $ids = $teams[$seat] ?? [];
            if (count($ids) !== $rules->teamSize() || count(array_unique($ids)) !== count($ids)) {
                throw new RuleViolation("Pick {$rules->teamSize()} different Champions.");
            }
            foreach ($ids as $i => $id) {
                $c = $rules->champion($id);
                $e->pieces[] = ['seat' => $seat, 'id' => $id, 'hp' => $c['hp'], 'max' => $c['hp'], 'hex' => $rules->d['starts'][(string) $seat][$i], 'cd' => 0, 'rooted' => false];
            }
        }

        return $e;
    }

    /**
     * A piece's numbers: its own when it carries them (a recruit in an Expedition), else its Champion's.
     *
     * @param  array<string, mixed>  $piece
     * @return array{speed: int, range: int, attack: int, ability: ?array<string, mixed>}
     */
    public function stats(array $piece): array
    {
        return $piece['stats'] ?? $this->rules->champion($piece['id']);
    }

    /**
     * A fight set up by its caller (an Expedition): any number of pieces a side, already placed, Health as it stands.
     *
     * @param  list<array<string, mixed>>  $pieces  each {seat, id, hp, max, hex, stats?}
     */
    public static function withPieces(array $pieces, ?SkirmishRules $rules = null, ?int $roundLimit = null, bool $overload = true): self
    {
        $e = new self($rules ?? SkirmishRules::default());
        foreach ($pieces as $p) {
            $e->pieces[] = ['cd' => 0, 'rooted' => false, ...$p];
        }
        $e->roundLimit = $roundLimit;
        $e->overload = $overload;

        return $e;
    }

    public function map(): HexMap
    {
        return $this->map;
    }

    public function rules(): SkirmishRules
    {
        return $this->rules;
    }

    public function awaitedSeat(): int
    {
        return $this->active;
    }

    public function isAnswering(): bool
    {
        return false;
    }

    public function isFinished(): bool
    {
        return $this->over;
    }

    public function turnNumber(): int
    {
        return 0;
    }

    public function winnerSeat(): ?int
    {
        return $this->winner;
    }

    /** @return list<Event> the other side wins */
    public function quit(int $seat): array
    {
        if ($this->over) {
            throw new RuleViolation('The skirmish is over.');
        }
        if (! in_array($seat, [1, 2], true)) {
            throw new RuleViolation('You are not in this skirmish.');
        }
        $this->over = true;
        $this->winner = $seat === 1 ? 2 : 1;
        $this->activation = null;
        $this->note(['kind' => 'quit', 'seat' => $seat]);

        return [new Event('skirmish_over', ['winner' => $this->winner, 'quit' => $seat])];
    }

    public function forceAdvance(): array
    {
        return $this->endTurn();
    }

    public function act(int $seat, array $action): array
    {
        if ($this->over) {
            throw new RuleViolation('The skirmish is over.');
        }
        if ($seat !== $this->active) {
            throw new RuleViolation('It is not your turn.');
        }

        return match ($action['type'] ?? null) {
            'move' => $this->move($this->piece($action), $this->hex($action['to'] ?? null)),
            'attack' => $this->attack($this->piece($action), $this->hex($action['target'] ?? null)),
            'ability' => $this->ability($this->piece($action), isset($action['target']) ? $this->hex($action['target']) : null),
            'end_turn' => $this->endTurn(),
            default => throw new RuleViolation('Unknown action.'),
        };
    }

    // ---- what a Champion may do -------------------------------------------------------------------------------

    /** Why this piece cannot act now, or null when it can. */
    public function cannotAct(int $p): ?string
    {
        $piece = $this->pieces[$p] ?? null;
        if ($piece === null || $piece['seat'] !== $this->active) {
            return 'That is not one of yours.';
        }
        if ($piece['hex'] === null) {
            return 'It has fallen.';
        }
        if ($this->activation !== null) {
            return $this->activation['piece'] === $p ? null : 'Another Champion is acting this turn.';
        }
        if ($this->lastUsed[$this->active] === $p && count($this->living($this->active)) > 1) {
            return 'It acted last turn: use another.';
        }

        return null;
    }

    /**
     * Where a piece can walk this turn, with the cost of getting there.
     *
     * @return array<string, int>
     */
    public function reachable(int $p): array
    {
        if ($this->cannotAct($p) !== null || ($this->activation['moved'] ?? false) || $this->pieces[$p]['rooted']) {
            return [];
        }
        $piece = $this->pieces[$p];
        $flies = $piece['id'] === 'aeronaut';
        $roots = $piece['id'] === 'rootwarden';
        $taken = $this->occupied();

        return $this->map->grid->reachable(
            Hex::fromKey((string) $piece['hex']),
            $this->stats($piece)['speed'],
            fn (Hex $h) => $this->map->isPassable($h) && ! isset($taken[$h->key()]),
            fn (Hex $h) => (! $flies && ! $roots && $this->map->terrainAt($h) === Terrain::Forest) ? 2 : 1,
            fn (Hex $a, Hex $b) => $flies || ! $this->map->hasWall($a, $b),
        );
    }

    /**
     * The tiles a piece walks, one by one, to get to `$to` (the cheapest way, by the rules `reachable` uses): what the board
     * shows, so a walk goes round Mountains, walls and other pieces instead of in a straight line.
     *
     * @return list<string> every tile after the one it starts on, ending on `$to`
     */
    public function walkPath(int $p, Hex $to): array
    {
        $piece = $this->pieces[$p];
        $flies = $piece['id'] === 'aeronaut';
        $roots = $piece['id'] === 'rootwarden';
        $taken = $this->occupied();
        $start = Hex::fromKey((string) $piece['hex']);
        $cost = [$start->key() => 0];
        $from = [];
        $queue = new \SplPriorityQueue;
        $queue->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
        $queue->insert($start, 0);
        while (! $queue->isEmpty()) {
            /** @var Hex $at */
            $at = $queue->extract();
            if ($at->equals($to)) {
                break;
            }
            foreach ($at->neighbors() as $n) {
                if (! $this->map->grid->contains($n) || ! $this->map->isPassable($n) || isset($taken[$n->key()]) || (! $flies && $this->map->hasWall($at, $n))) {
                    continue;
                }
                $d = $cost[$at->key()] + ((! $flies && ! $roots && $this->map->terrainAt($n) === Terrain::Forest) ? 2 : 1);
                if (! isset($cost[$n->key()]) || $d < $cost[$n->key()]) {
                    $cost[$n->key()] = $d;
                    $from[$n->key()] = $at->key();
                    $queue->insert($n, -$d);
                }
            }
        }
        $path = [];
        for ($k = $to->key(); $k !== $start->key() && isset($from[$k]); $k = $from[$k]) {
            array_unshift($path, $k);
        }

        return $path;
    }

    /** @return list<string> the enemies this piece can attack from where it stands */
    public function attackTargets(int $p): array
    {
        if ($this->cannotAct($p) !== null) {
            return [];
        }
        $piece = $this->pieces[$p];

        return $this->enemiesInSight($piece, $this->stats($piece)['range']);
    }

    /** @return ?list<string> what this piece's ability can be aimed at (an empty list for one that needs no target), or null when it cannot be used */
    public function abilityTargets(int $p): ?array
    {
        if ($this->cannotAct($p) !== null || $this->pieces[$p]['cd'] > 0) {
            return null;
        }
        $piece = $this->pieces[$p];
        $ab = $this->stats($piece)['ability'];
        if ($ab === null) {
            return null;
        }
        if ($ab['kind'] === 'aimed' && ($this->activation['moved'] ?? false)) {
            return null;
        }
        $at = Hex::fromKey((string) $piece['hex']);
        $taken = $this->occupied();

        return match ($ab['target']) {
            'self' => [],
            'enemy' => $this->enemiesInSight($piece, (int) $ab['range']),
            'ally' => $this->woundedAlliesInSight($p, (int) $ab['range']) ?: null,
            'tile' => array_values(array_map(fn (Hex $h) => $h->key(), array_filter($this->map->grid->inRange($at, (int) $ab['range']), fn (Hex $h) => ! $h->equals($at) && $this->map->isPassable($h) && ! isset($taken[$h->key()])))),
            default => null,
        };
    }

    // ---- actions --------------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function move(int $p, Hex $to): array
    {
        $this->assertCanAct($p);
        if ($this->pieces[$p]['rooted']) {
            throw new RuleViolation('It is held by roots this turn.');
        }
        if ($this->activation['moved'] ?? false) {
            throw new RuleViolation('It has already moved.');
        }
        if (! isset($this->reachable($p)[$to->key()])) {
            throw new RuleViolation('It cannot get there.');
        }
        $from = $this->pieces[$p]['hex'];
        $path = $this->walkPath($p, $to);
        $this->activation = ['piece' => $p, 'moved' => true];
        $this->pieces[$p]['hex'] = $to->key();
        $this->note(['kind' => 'move', 'piece' => $p, 'from' => $from, 'to' => $to->key(), 'path' => $path]);

        return [new Event('skirmish_move', ['piece' => $p, 'from' => $from, 'to' => $to->key(), 'path' => $path])];
    }

    /** @return list<Event> */
    private function attack(int $p, Hex $target): array
    {
        $this->assertCanAct($p);
        if (! in_array($target->key(), $this->attackTargets($p), true)) {
            throw new RuleViolation('No enemy there in range and in sight.');
        }
        $amount = $this->stats($this->pieces[$p])['attack'];
        $this->activation ??= ['piece' => $p, 'moved' => false];
        $this->hit($p, $this->pieceAt($target->key()), $amount, 'attack');

        return $this->endTurn();
    }

    /** @return list<Event> */
    private function ability(int $p, ?Hex $target): array
    {
        $this->assertCanAct($p);
        $targets = $this->abilityTargets($p);
        if ($targets === null) {
            throw new RuleViolation($this->pieces[$p]['cd'] > 0 ? 'Its ability is resting.' : 'It cannot use that now.');
        }
        $piece = $this->pieces[$p];
        $ab = (array) $this->stats($piece)['ability'];
        if ($ab['target'] !== 'self' && ($target === null || ! in_array($target->key(), $targets, true))) {
            throw new RuleViolation('Pick a target it can reach.');
        }
        $this->activation ??= ['piece' => $p, 'moved' => false];
        $amount = (int) $ab['amount'];
        $at = Hex::fromKey((string) $piece['hex']);
        $this->note(['kind' => 'ability', 'piece' => $p, 'name' => $ab['name'], 'target' => $target?->key()]);
        switch ($ab['kind']) {
            case 'slam':
            case 'swarm':
                foreach ($this->enemiesWithin($piece['seat'], $at, (int) $ab['range']) as $e) {
                    $this->hit($p, $e, $amount, 'ability');
                }
                break;
            case 'aimed':
            case 'haunt':
            case 'entangle':
                $victim = $this->pieceAt((string) $target?->key());
                $this->hit($p, $victim, $amount, 'ability');
                if ($ab['kind'] === 'haunt') {
                    $this->pieces[$p]['hp'] = min($this->pieces[$p]['max'], $this->pieces[$p]['hp'] + (int) $ab['heal']);
                }
                if ($ab['kind'] === 'entangle' && $this->pieces[$victim]['hex'] !== null) {
                    $this->pieces[$victim]['rooted'] = true;
                }
                break;
            case 'mend':
                $victim = $this->pieceAt((string) $target?->key());
                $healed = min($amount, $this->pieces[$victim]['max'] - $this->pieces[$victim]['hp']);
                $this->pieces[$victim]['hp'] += $healed;
                $this->note(['kind' => 'heal', 'piece' => $victim, 'amount' => $healed, 'by' => $p]);
                break;
            case 'pull':
                $victim = $this->pieceAt((string) $target?->key());
                if ($this->pieces[$victim]['id'] !== 'warden') {
                    $this->pull($victim, $at, 2);
                }
                $this->hit($p, $victim, $amount, 'ability');
                break;
            case 'shadowstep':
            case 'dive':
                $this->pieces[$p]['hex'] = (string) $target?->key();
                $landed = Hex::fromKey((string) $target?->key());
                $near = $this->enemiesWithin($piece['seat'], $landed, 1);
                if ($ab['kind'] === 'shadowstep') {
                    usort($near, fn (int $a, int $b) => $this->pieces[$a]['hp'] <=> $this->pieces[$b]['hp']);
                    $near = array_slice($near, 0, 1);
                }
                foreach ($near as $e) {
                    $this->hit($p, $e, $amount, 'ability');
                }
                break;
        }
        $this->pieces[$p]['cd'] = (int) $ab['cooldown'];

        return $this->endTurn();
    }

    /** @return list<Event> */
    private function endTurn(): array
    {
        $events = [];
        if ($this->activation !== null) {
            $p = $this->activation['piece'];
            $this->lastUsed[$this->active] = $p;
            $this->pieces[$p]['rooted'] = false;
            $hex = $this->pieces[$p]['hex'];
            if ($this->overload && $hex !== null && $this->map->terrainAt(Hex::fromKey($hex)) === Terrain::ReactorCore && $this->pieces[$p]['hp'] < $this->pieces[$p]['max']) {
                $this->pieces[$p]['hp'] = min($this->pieces[$p]['max'], $this->pieces[$p]['hp'] + (int) $this->rules->d['core_heal']);
                $this->note(['kind' => 'heal', 'piece' => $p, 'amount' => (int) $this->rules->d['core_heal']]);
            }
        } else {
            $this->note(['kind' => 'pass', 'seat' => $this->active]);
        }
        $this->activation = null;
        if ($this->checkOver()) {
            return [...$events, new Event('skirmish_over', ['winner' => $this->winner])];
        }
        $this->active = $this->active === 1 ? 2 : 1;
        if ($this->active === 1) {
            $this->round++;
            if ($this->round > ($this->roundLimit ?? (int) $this->rules->d['round_limit'])) {
                $this->finishOnTime();

                return [...$events, new Event('skirmish_over', ['winner' => $this->winner])];
            }
        }
        foreach ($this->pieces as $i => $piece) {
            if ($piece['seat'] === $this->active && $piece['cd'] > 0) {
                $this->pieces[$i]['cd']--;
            }
        }
        // the core overloads late on: Champions of the side whose turn it is take 1 damage when far from it
        if ($this->overload && $this->round >= (int) $this->rules->d['overload_from']) {
            foreach ($this->living($this->active) as $i) {
                if (Hex::fromKey((string) $this->pieces[$i]['hex'])->distanceTo(new Hex(0, 0)) > (int) $this->rules->d['overload_radius']) {
                    $this->hit($i, $i, 1, 'overload');
                }
            }
            if ($this->checkOver()) {
                return [...$events, new Event('skirmish_over', ['winner' => $this->winner])];
            }
        }

        return [...$events, new Event('skirmish_turn', ['seat' => $this->active, 'round' => $this->round])];
    }

    // ---- helpers ----------------------------------------------------------------------------------------------

    private function hit(int $from, int $victim, int $amount, string $how): void
    {
        $this->pieces[$victim]['hp'] = max(0, $this->pieces[$victim]['hp'] - $amount);
        $this->note(['kind' => 'hit', 'piece' => $from, 'victim' => $victim, 'amount' => $amount, 'how' => $how]);
        if ($this->pieces[$victim]['hp'] === 0) {
            $this->note(['kind' => 'fall', 'piece' => $victim, 'at' => $this->pieces[$victim]['hex']]);
            $this->pieces[$victim]['hex'] = null;
        }
    }

    /** Drag a piece up to `steps` tiles toward `to`, stopping at anything in the way. */
    private function pull(int $victim, Hex $to, int $steps): void
    {
        for ($i = 0; $i < $steps; $i++) {
            $at = Hex::fromKey((string) $this->pieces[$victim]['hex']);
            if ($at->distanceTo($to) <= 1) {
                return;
            }
            $next = null;
            foreach ($at->neighbors() as $n) {
                if ($n->distanceTo($to) < $at->distanceTo($to) && $this->map->isPassable($n) && ! isset($this->occupied()[$n->key()]) && ! $this->map->hasWall($at, $n)
                    && ($next === null || strcmp($n->key(), $next->key()) < 0)) {
                    $next = $n;
                }
            }
            if ($next === null) {
                return;
            }
            $this->pieces[$victim]['hex'] = $next->key();
        }
    }

    /**
     * @param  array{seat: int, id: string, hp: int, max: int, hex: ?string, cd: int, rooted: bool, name?: string, stats?: array<string, mixed>, member?: int}  $piece
     * @return list<string>
     */
    private function enemiesInSight(array $piece, int $range): array
    {
        $at = Hex::fromKey((string) $piece['hex']);
        $out = [];
        foreach ($this->enemiesWithin($piece['seat'], $at, $range) as $e) {
            $there = Hex::fromKey((string) $this->pieces[$e]['hex']);
            if ($this->canSee($at, $there)) {
                $out[] = $there->key();
            }
        }

        return $out;
    }

    /** @return list<string> the hurt pieces of its own side (itself included) it can see within `$range` */
    private function woundedAlliesInSight(int $p, int $range): array
    {
        $at = Hex::fromKey((string) $this->pieces[$p]['hex']);
        $out = [];
        foreach ($this->pieces as $piece) {
            if ($piece['seat'] === $this->pieces[$p]['seat'] && $piece['hex'] !== null && $piece['hp'] < $piece['max']) {
                $there = Hex::fromKey($piece['hex']);
                if ($there->distanceTo($at) <= $range && $this->canSee($at, $there)) {
                    $out[] = $there->key();
                }
            }
        }

        return $out;
    }

    public function canSee(Hex $a, Hex $b): bool
    {
        return ! $this->map->wallBetween($a, $b) && $this->map->grid->hasLineOfSight($a, $b, fn (Hex $h) => $this->map->terrainAt($h) === Terrain::Mountain);
    }

    /** @return list<int> enemy pieces of `seat` standing within `range` of `at` */
    private function enemiesWithin(int $seat, Hex $at, int $range): array
    {
        $out = [];
        foreach ($this->pieces as $i => $p) {
            if ($p['seat'] !== $seat && $p['hex'] !== null && Hex::fromKey($p['hex'])->distanceTo($at) <= $range) {
                $out[] = $i;
            }
        }

        return $out;
    }

    /** @return array<string, int> tile => piece */
    public function occupied(): array
    {
        $out = [];
        foreach ($this->pieces as $i => $p) {
            if ($p['hex'] !== null) {
                $out[$p['hex']] = $i;
            }
        }

        return $out;
    }

    private function pieceAt(string $key): int
    {
        return $this->occupied()[$key] ?? throw new RuleViolation('Nobody stands there.');
    }

    /** @return list<int> */
    public function living(int $seat): array
    {
        return array_keys(array_filter($this->pieces, fn (array $p) => $p['seat'] === $seat && $p['hex'] !== null));
    }

    private function checkOver(): bool
    {
        foreach ([1, 2] as $seat) {
            if ($this->living($seat) === []) {
                $this->over = true;
                $this->winner = $seat === 1 ? 2 : 1;

                return true;
            }
        }

        return false;
    }

    private function finishOnTime(): void
    {
        $this->over = true;
        if ($this->timeWinner !== null && $this->living($this->timeWinner) !== []) {
            $this->winner = $this->timeWinner;

            return;
        }
        $score = fn (int $seat) => [count($this->living($seat)), array_sum(array_map(fn (int $i) => $this->pieces[$i]['hp'], $this->living($seat)))];
        $cmp = $score(1) <=> $score(2);
        $this->winner = $cmp === 0 ? null : ($cmp > 0 ? 1 : 2);
    }

    private function assertCanAct(int $p): void
    {
        $why = $this->cannotAct($p);
        if ($why !== null) {
            throw new RuleViolation($why);
        }
    }

    /** @param  array<string, mixed>  $action */
    private function piece(array $action): int
    {
        $p = $action['piece'] ?? null;
        if (! is_int($p) && ! (is_string($p) && ctype_digit($p))) {
            throw new RuleViolation('Pick one of your Champions.');
        }

        return (int) $p;
    }

    private function hex(mixed $key): Hex
    {
        try {
            return Hex::fromKey((string) $key);
        } catch (\InvalidArgumentException) {
            throw new RuleViolation('Pick a tile.');
        }
    }

    /** @param  array<string, mixed>  $entry */
    private function note(array $entry): void
    {
        // `n` counts the notes ever made, so a page that sees only the last few can tell which are new
        $n = ($this->log === [] ? 0 : (int) (end($this->log)['n'] ?? count($this->log))) + 1;
        $this->log[] = ['n' => $n, 'round' => $this->round, 'seat' => $this->active, ...$entry];
        $this->log = array_slice($this->log, -24);
    }

    public function toArray(): array
    {
        return ['pieces' => $this->pieces, 'active' => $this->active, 'round' => $this->round, 'activation' => $this->activation, 'last_used' => $this->lastUsed, 'winner' => $this->winner, 'over' => $this->over, 'log' => $this->log, 'round_limit' => $this->roundLimit, 'overload' => $this->overload, 'time_winner' => $this->timeWinner];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, ?SkirmishRules $rules = null): self
    {
        $e = new self($rules ?? SkirmishRules::default());
        $e->pieces = $d['pieces'] ?? [];
        $e->active = (int) ($d['active'] ?? 1);
        $e->round = (int) ($d['round'] ?? 1);
        $e->activation = $d['activation'] ?? null;
        $e->lastUsed = [1 => $d['last_used'][1] ?? $d['last_used']['1'] ?? null, 2 => $d['last_used'][2] ?? $d['last_used']['2'] ?? null];
        $e->winner = $d['winner'] ?? null;
        $e->over = (bool) ($d['over'] ?? false);
        $e->log = $d['log'] ?? [];
        $e->roundLimit = $d['round_limit'] ?? null;
        $e->overload = (bool) ($d['overload'] ?? true);
        $e->timeWinner = $d['time_winner'] ?? null;

        return $e;
    }
}
