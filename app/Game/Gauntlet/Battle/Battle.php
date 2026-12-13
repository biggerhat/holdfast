<?php

namespace App\Game\Gauntlet\Battle;

use App\Game\Board\HexMap;
use App\Game\Board\Terrain;
use App\Game\Gauntlet\Run\Items;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use InvalidArgumentException;

/**
 * One fight, as a pure function of the map and the two boards: no randomness, integer maths only, so the same input
 * always produces the same events. A tick is a tenth of a second.
 *
 * Fair to both sides by construction: units decide from the board as it stood at the start of the tick, ties are
 * broken by position relative to the unit's own side (so mirrored boards play out as mirror images), and anything that
 * still has to be ordered goes by id, reversed on odd ticks. Damage lands at once but a unit that dies is only removed at
 * the end of the tick, so two units that kill each other in the same tick both land their hit.
 */
final class Battle
{
    public const MAX_TICKS = 600;

    public const SUDDEN_DEATH_FROM = 300;

    public const CORE_ENERGY = 5;

    /** How many tiles farther than the nearest enemy an assassin or marksman looks for a weaker target. */
    private const PICK_REACH = 1;

    private const STAR_PCT = [1 => 100, 2 => 180, 3 => 320];

    /** @var array<int, Combatant> */
    private array $units = [];

    /** @var array<string, int> hex key => unit id of whoever stands there */
    private array $occupied = [];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** @var list<array<string, mixed>> every unit as the fight began */
    private array $initial = [];

    /** The tick being played, for the things that need to know the time (taunts, statuses). */
    private int $now = 0;

    /** The index of the attack event being played, so a crit can be written onto it. */
    private int $attackEvent = 0;

    private function __construct(private readonly HexMap $map, private readonly UnitRegistry $registry, private readonly int $seed = 0) {}

    /**
     * @param  list<array{unit: string, hex: string, star?: int}>  $a  side A's board
     * @param  list<array{unit: string, hex: string, star?: int}>  $b
     */
    public static function run(HexMap $map, array $a, array $b, ?UnitRegistry $registry = null, int $seed = 0): BattleResult
    {
        $battle = new self($map, $registry ?? UnitRegistry::default(), $seed);
        $battle->setup('a', $a);
        $battle->setup('b', $b);

        return $battle->fight();
    }

    /** @param  list<array{unit: string, hex: string, star?: int, bonus?: array<string, int>, items?: array<string, string>}>  $board */
    private function setup(string $side, array $board): void
    {
        $reached = $this->reachedTiers($board);
        $buffs = array_map(fn (array $tier) => $tier['buffs'] ?? [], $reached);
        foreach ($board as $placed) {
            $def = $this->registry->unit($placed['unit']);
            $star = $placed['star'] ?? 1;
            $starPct = self::STAR_PCT[$star] ?? throw new InvalidArgumentException("A unit is 1 to 3 stars, not {$star}.");
            $hex = Hex::fromKey($placed['hex']);
            if (! $this->map->isPassable($hex)) {
                throw new InvalidArgumentException("Tile {$hex->key()} cannot hold a unit.");
            }
            if (isset($this->occupied[$hex->key()])) {
                throw new InvalidArgumentException("Tile {$hex->key()} already holds a unit.");
            }
            $carried = array_fill_keys(UnitRegistry::BUFFS, 0);
            // buffs from outside the board's traits, such as a Commander's
            $bonusRules = [];
            // what the unit carries counts like any other bonus
            $given = $placed['bonus'] ?? [];
            foreach (Items::default()->bonusOf($placed['items'] ?? []) as $key => $amount) {
                $given[$key] = ($given[$key] ?? 0) + $amount;
            }
            foreach ($given as $key => $amount) {
                if (isset($carried[$key])) {
                    $carried[$key] += $amount;
                } elseif (str_starts_with($key, UnitRegistry::COUNTS)) {
                    continue; // a relic's "counts as": read once for the whole board by reachedTiers
                } else {
                    $bonusRules[$key] = $amount; // a rule (evade, opening haste...) the Commander grants
                }
            }
            // where it stands decides a few of a unit's buffs: row 1 is the front (nearest the enemy), row 3 the back
            $row = self::relative($side, $hex)[1];
            foreach (['front_armor' => ['armor', $row <= 1], 'front_hp_pct' => ['hp_pct', $row <= 1], 'back_attack_pct' => ['attack_pct', $row >= 3], 'back_haste_pct' => ['attack_speed_pct', $row >= 3]] as $rule => [$buff, $here]) {
                if ($here) {
                    $carried[$buff] += $bonusRules[$rule] ?? 0;
                }
                unset($bonusRules[$rule]);
            }
            foreach ($this->registry->traitsFor($def['id'], $star) as $trait) {
                foreach ($buffs[$trait] ?? [] as $key => $amount) {
                    $carried[$key] += $amount;
                }
            }
            $s = $def['stats'];
            $id = count($this->units) + 1;
            [$rules, $ability] = $this->rulesAndAbility($def, $star, $reached);
            $this->units[$id] = new Combatant(
                $id, $side, $def['id'], $star, $hex,
                intdiv($s['hp'] * $starPct * (100 + $carried['hp_pct']), 10000),
                intdiv($s['attack'] * $starPct * (100 + $carried['attack_pct']), 10000),
                $s['range'],
                max(1, intdiv($s['attack_interval'] * 100, 100 + $carried['attack_speed_pct'])),
                $s['move_interval'],
                $def['energy']['max'] ?? 0,
                $def['energy']['per_attack'] ?? 0,
                $ability,
                $starPct,
                $def['energy']['start'] ?? 0,
                $def['energy']['per_hit'] ?? 0,
                $def['energy']['per_second'] ?? 0,
                max(0, ($s['armor'] ?? 0) + $carried['armor']),
                min(100, ($s['crit_pct'] ?? 0) + $carried['crit_pct']),
                ($s['crit_dmg_pct'] ?? 150) + $carried['crit_dmg_pct'],
            );
            $this->occupied[$hex->key()] = $id;
            $unit = $this->units[$id];
            foreach ($bonusRules as $key => $amount) {
                $rules[$key] = ($rules[$key] ?? 0) + $amount;
            }
            $unit->rules = $rules;
            $unit->role = $def['role'] ?? '';
            $unit->attackKind = $def['attack'] ?? ['kind' => 'normal'];
            $unit->critKey = $def['id'].'|'.$star.'|'.implode(',', self::relative($side, $hex));
            if ($unit->maxEnergy > 0 && ($rules['opening_energy'] ?? 0) > 0) {
                $unit->energy = min($unit->maxEnergy, $unit->energy + $rules['opening_energy']);
            }
            $this->initial[] = ['id' => $id, 'side' => $side, 'unit' => $unit->unit, 'star' => $star, 'hex' => $hex->key(), 'max_hp' => $unit->maxHp, 'max_energy' => $unit->maxEnergy, 'energy' => $unit->energy];
        }
    }

    /**
     * The tier each trait has reached on this board (by distinct unit ids), whole: its buffs and its rules.
     *
     * @param  list<array{unit: string, hex: string, star?: int}>  $board
     * @return array<string, array<string, mixed>>
     */
    private function reachedTiers(array $board): array
    {
        $distinct = [];
        $extra = [];
        foreach ($board as $i => $placed) {
            foreach ($this->registry->traitsFor($placed['unit'], $placed['star'] ?? 1) as $trait) {
                // veterans are counted one by one, every other trait by distinct unit
                $distinct[$trait][UnitRegistry::countKey($trait, $i, $placed['unit'])] = true;
            }
            foreach ($placed['bonus'] ?? [] as $key => $amount) {
                if (str_starts_with($key, UnitRegistry::COUNTS)) {
                    $extra[substr($key, strlen(UnitRegistry::COUNTS))] = max($extra[substr($key, strlen(UnitRegistry::COUNTS))] ?? 0, $amount);
                }
            }
        }
        $out = [];
        foreach ($distinct as $trait => $ids) {
            $reached = null;
            $have = count($ids) + ($extra[$trait] ?? 0);
            foreach ($this->registry->trait($trait)['tiers'] as $tier) {
                if ($have >= $tier['count']) {
                    $reached = $tier;
                }
            }
            if ($reached !== null) {
                $out[$trait] = $reached;
            }
        }

        return $out;
    }

    /**
     * What a unit carries into the fight: its rules (its traits' reached tiers, its passive and the perks of its stars,
     * summed by name) and its ultimate with any extra effects a perk adds.
     *
     * @param  array<string, mixed>  $def
     * @param  array<string, array<string, mixed>>  $reached
     * @return array{0: array<string, int>, 1: ?array<string, mixed>}
     */
    private function rulesAndAbility(array $def, int $star, array $reached): array
    {
        $rules = [];
        $add = function (array $more) use (&$rules) {
            foreach ($more as $rule => $amount) {
                $rules[$rule] = ($rules[$rule] ?? 0) + $amount;
            }
        };
        foreach ($this->registry->traitsFor($def['id'], $star) as $trait) {
            $add($reached[$trait]['rules'] ?? []);
        }
        $add($def['passive']['rules'] ?? []);
        $ability = $def['ability'] ?? null;
        foreach ([2, 3] as $at) {
            if ($star >= $at && isset($def['star_perks'][$at])) {
                $perk = $def['star_perks'][$at];
                $add($perk['rules'] ?? []);
                if ($ability !== null && ($perk['effects'] ?? []) !== []) {
                    $ability['effects'] = [...$ability['effects'], ...$perk['effects']];
                }
            }
        }

        return [$rules, $ability];
    }

    private function fight(): BattleResult
    {
        $ticks = 0;
        $this->opening();
        for ($t = 0; $t < self::MAX_TICKS; $t++) {
            $ticks = $t;
            $this->tick($t);
            if ($t % 10 === 0) {
                $this->coreEnergy($t);
                $this->tickDots($t);
                $this->expire($t);
                $this->regenerate($t);
                $this->trickleEnergy($t);
                if ($t >= self::SUDDEN_DEATH_FROM) {
                    $this->suddenDeath($t);
                }
            }
            $this->removeDead($t);
            if ($this->sideAlive('a') === 0 || $this->sideAlive('b') === 0) {
                break;
            }
        }

        $a = $this->sideAlive('a');
        $b = $this->sideAlive('b');
        $winner = match (true) {
            $a > 0 && $b === 0 => 'a',
            $b > 0 && $a === 0 => 'b',
            $a === 0 && $b === 0 => 'draw',
            default => $this->healthLeader(),
        };
        $this->events[] = ['t' => $ticks, 'type' => 'end', 'winner' => $winner];
        $survivors = [];
        foreach ($this->units as $c) {
            if ($c->alive() && ! $c->summoned && $c->side === $winner) {
                $survivors[] = ['id' => $c->id, 'unit' => $c->unit, 'star' => $c->star, 'hp' => $c->hp];
            }
        }

        return new BattleResult($winner, $ticks, $survivors, $this->events, $this->initial);
    }

    /** Units of the board still standing (what was called in does not count: a side is beaten when its own units are). */
    private function sideAlive(string $side): int
    {
        return count(array_filter($this->units, fn (Combatant $c) => $c->side === $side && ! $c->summoned && $c->alive()));
    }

    /** At the tick limit: whoever has the larger share of their starting health left, else a draw. */
    private function healthLeader(): string
    {
        $share = ['a' => [0, 0], 'b' => [0, 0]];
        foreach ($this->units as $c) {
            if ($c->summoned) {
                continue;
            }
            $share[$c->side][0] += max(0, $c->hp);
            $share[$c->side][1] += $c->maxHp;
        }
        // compare hp_a / max_a with hp_b / max_b without dividing
        $left = $share['a'][0] * $share['b'][1];
        $right = $share['b'][0] * $share['a'][1];

        return $left === $right ? 'draw' : ($left > $right ? 'a' : 'b');
    }

    /**
     * Every unit that may act decides from the board as it stood at the start of the tick, then the decisions are
     * carried out: casts, then attacks, then moves. Nobody reacts to a move made in the same tick, and a stun that lands
     * this tick stops what a unit decides from the next one on (so neither side's cast order can cancel the other's action).
     */
    private function tick(int $t): void
    {
        $this->now = $t;
        $order = array_keys($this->units);
        if ($t % 2 === 1) {
            $order = array_reverse($order);
        }
        $intents = [];
        foreach ($order as $id) {
            $c = $this->units[$id];
            if (! $c->removed && $c->nextAct <= $t && $c->stunUntil <= $t) {
                $intents[$id] = $this->decide($c);
            }
        }
        foreach (['cast', 'attack'] as $kind) {
            foreach ($intents as $id => $intent) {
                if ($intent['kind'] === $kind) {
                    $this->carryOut($this->units[$id], $intent['target'], $kind, $t);
                }
            }
        }
        $this->resolveMoves($intents, $t);
        foreach ($intents as $id => $intent) {
            if ($intent['kind'] === 'wait') {
                $this->units[$id]->nextAct = $t + 1;
            }
        }
    }

    /** @return array{kind: 'cast'|'attack'|'move'|'wait', target: ?Combatant, step: ?Hex} */
    private function decide(Combatant $c): array
    {
        $target = $c->summoned && $c->attack <= 0 ? null : $this->pickTarget($c);
        if ($target === null) {
            return ['kind' => 'wait', 'target' => null, 'step' => null];
        }
        $taunted = $target->tauntUntil > $this->now;
        $diver = $c->role === 'assassin' || $c->role === 'marksman';
        // a unit chasing a target out of reach does not walk past an enemy it could hit now (an assassin or a marksman still
        // goes for the weak one while there is a way to it)
        if (! $this->canAttack($c, $target) && ! $taunted && ! $diver && ($near = $this->inReach($c)) !== null) {
            $target = $near;
            $c->target = $near->id;
        }
        if ($this->canAttack($c, $target)) {
            return $this->strikeIntent($c, $target);
        }
        // a barricade or a turret stays where it was put
        if ($c->summoned && $c->moveInterval <= 0) {
            return ['kind' => 'wait', 'target' => $target, 'step' => null];
        }
        $step = $this->stepToward($c, $target);
        if ($step === null) {
            // the target is walled in by other units: hit what is in reach, or go for the nearest enemy there is a way to,
            // rather than stand and wait for the crowd to clear
            if (($near = $this->inReach($c)) !== null) {
                $c->target = $near->id;

                return $this->strikeIntent($c, $near);
            }
            foreach ($this->enemiesByDistance($c) as $other) {
                if ($other !== $target && ($step = $this->stepToward($c, $other, around: true)) !== null) {
                    $c->target = $other->id;

                    return ['kind' => 'move', 'target' => $other, 'step' => $step];
                }
            }
        }

        return $step === null ? ['kind' => 'wait', 'target' => $target, 'step' => null] : ['kind' => 'move', 'target' => $target, 'step' => $step];
    }

    /** @return array{kind: 'cast'|'attack', target: Combatant, step: null} */
    private function strikeIntent(Combatant $c, Combatant $target): array
    {
        $ready = $c->ability !== null && $c->maxEnergy > 0 && $c->energy >= $c->maxEnergy;

        return ['kind' => $ready ? 'cast' : 'attack', 'target' => $target, 'step' => null];
    }

    /** The enemy this unit can hit from where it stands (the weakest for an assassin or a marksman, else the nearest), or null. */
    private function inReach(Combatant $c): ?Combatant
    {
        $diver = $c->role === 'assassin' || $c->role === 'marksman';
        $best = null;
        foreach ($this->units as $other) {
            if ($other->side === $c->side || ! $other->alive() || ! $this->canAttack($c, $other)) {
                continue;
            }
            $dist = $c->hex->distanceTo($other->hex);
            $key = $diver ? [$other->hp, $dist, ...self::relative($c->side, $other->hex)] : [$dist, $other->hp, ...self::relative($c->side, $other->hex)];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $other];
            }
        }

        return $best[1] ?? null;
    }

    /** @return list<Combatant> enemies standing, nearest first */
    private function enemiesByDistance(Combatant $c): array
    {
        $keyed = [];
        foreach ($this->units as $other) {
            if ($other->side !== $c->side && $other->alive()) {
                $keyed[] = [[$c->hex->distanceTo($other->hex), ...self::relative($c->side, $other->hex)], $other];
            }
        }
        usort($keyed, fn (array $x, array $y) => $x[0] <=> $y[0]);

        return array_column($keyed, 1);
    }

    private function carryOut(Combatant $c, Combatant $target, string $kind, int $t): void
    {
        if ($kind === 'cast') {
            $this->cast($c, $target, $t);
        } else {
            $kind = $c->attackKind['kind'];
            $ally = $this->allyFor($c, $kind);
            $event = ['t' => $t, 'type' => 'attack', 'id' => $c->id, 'target' => ($ally ?? $target)->id];
            if ($kind !== 'normal') {
                $event['kind'] = $kind;
            }
            $this->events[] = $event;
            $attackAt = array_key_last($this->events);
            $this->attackEvent = $attackAt;
            if ($ally !== null) {
                $this->support($c, $ally, $t);
            } else {
                $this->strike($c, $target, $t);
            }
            $c->energy = min($c->maxEnergy, $c->energy + $c->energyPerAttack);
            $this->events[$attackAt]['energy'] = $c->energy;
        }
        $c->nextAct = $t + $c->interval($c->attackInterval, $t, $this->swarmBonus($c) - $this->slowAura($c));
    }

    /**
     * Carry out the moves decided this tick. Two units after the same tile: the lower id gets it on even ticks and the
     * higher on odd ones, and the other waits a tick. A tile taken meanwhile (a unit shoved onto it) also makes a unit wait.
     *
     * @param  array<int, array{kind: string, target: ?Combatant, step: ?Hex}>  $intents
     */
    private function resolveMoves(array $intents, int $t): void
    {
        $byTile = [];
        foreach ($intents as $id => $intent) {
            if ($intent['kind'] === 'move') {
                $byTile[$intent['step']->key()][] = $id;
            }
        }
        foreach ($byTile as $key => $ids) {
            sort($ids);
            $winner = $t % 2 === 0 ? $ids[0] : $ids[count($ids) - 1];
            foreach ($ids as $id) {
                $c = $this->units[$id];
                if ($id !== $winner || isset($this->occupied[$key])) {
                    $c->nextAct = $t + 1;

                    continue;
                }
                $step = $intents[$id]['step'];
                $this->events[] = ['t' => $t, 'type' => 'move', 'id' => $id, 'from' => $c->hex->key(), 'to' => $key];
                unset($this->occupied[$c->hex->key()]);
                $c->hex = $step;
                $this->occupied[$key] = $id;
                $c->nextAct = $t + $c->interval($c->moveInterval, $t) * $this->map->terrainAt($step)->moveCost();
            }
        }
    }

    /**
     * Ties are broken by where things are relative to the unit's own side (side B sees the board turned half a turn),
     * never by id or by absolute position, so two mirrored boards play out as mirror images.
     *
     * @return array{int, int}
     */
    private static function relative(string $side, Hex $hex): array
    {
        return $side === 'a' ? [$hex->q, $hex->r] : [-$hex->q, -$hex->r];
    }

    /** The rank of a direction for a side: B counts its directions from the opposite one. */
    private static function rank(string $side, int $direction): int
    {
        return ($direction + ($side === 'a' ? 0 : 3)) % 6;
    }

    private function pickTarget(Combatant $c): ?Combatant
    {
        // a taunting enemy pulls every eye to itself
        $best = null;
        foreach ($this->units as $other) {
            if ($other->side !== $c->side && $other->hp > 0 && ! $other->removed && $other->tauntUntil > $this->now) {
                $key = [$c->hex->distanceTo($other->hex), ...self::relative($c->side, $other->hex)];
                if ($best === null || $key < $best[0]) {
                    $best = [$key, $other];
                }
            }
        }
        if ($best !== null) {
            $c->target = $best[1]->id;

            return $best[1];
        }
        // assassins and marksmen go for the weakest enemy within reach, so they pick off the squishy and finish the wounded
        if (($c->role === 'assassin' || $c->role === 'marksman')) {
            $weakest = null;
            $nearest = null;
            foreach ($this->units as $other) {
                if ($other->side !== $c->side && $other->alive()) {
                    $nearest = min($nearest ?? PHP_INT_MAX, $c->hex->distanceTo($other->hex));
                }
            }
            foreach ($this->units as $other) {
                $dist = $c->hex->distanceTo($other->hex);
                if ($other->side === $c->side || ! $other->alive() || $dist > $nearest + self::PICK_REACH) {
                    continue;
                }
                $key = [$other->hp, $dist, ...self::relative($c->side, $other->hex)];
                if ($weakest === null || $key < $weakest[0]) {
                    $weakest = [$key, $other];
                }
            }
            if ($weakest !== null) {
                $c->target = $weakest[1]->id;

                return $weakest[1];
            }
        }
        if ($c->target !== null && $this->units[$c->target]->hp > 0 && ! $this->units[$c->target]->removed) {
            return $this->units[$c->target];
        }
        $best = null;
        foreach ($this->units as $other) {
            if ($other->side === $c->side || $other->hp <= 0 || $other->removed) {
                continue;
            }
            $key = [$c->hex->distanceTo($other->hex), ...self::relative($c->side, $other->hex)];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $other];
            }
        }
        $c->target = $best[1]->id ?? null;

        return $best[1] ?? null;
    }

    /** In range, with no wall on the line and no Mountain in the way. */
    private function canAttack(Combatant $c, Combatant $target): bool
    {
        if ($c->hex->distanceTo($target->hex) > $c->range || $this->map->wallBetween($c->hex, $target->hex)) {
            return false;
        }

        return $this->map->grid->hasLineOfSight($c->hex, $target->hex, fn (Hex $h) => $this->map->terrainAt($h)->blocksSight());
    }

    /**
     * The free neighbouring tile that is closest to the target by walking, or null when there is none better. The way goes
     * around other units where there is one; where units block every way, it goes by the ground alone (so a unit still closes
     * in behind the crowd), unless $around asks for a way that is open now.
     */
    private function stepToward(Combatant $c, Combatant $target, bool $around = false): ?Hex
    {
        $dist = $this->walkingDistances($target->hex, $c);
        if (! isset($dist[$c->hex->key()]) && ! $around) {
            $dist = $this->walkingDistances($target->hex);
        }
        $here = $dist[$c->hex->key()] ?? null;
        if ($here === null) {
            return null;
        }
        $best = null;
        foreach (range(0, 5) as $dir) {
            $n = $c->hex->neighbor($dir);
            if (! $this->map->grid->contains($n) || ! $this->canStep($c->hex, $n) || isset($this->occupied[$n->key()])) {
                continue;
            }
            $d = $dist[$n->key()] ?? null;
            if ($d === null || $d >= $here) {
                continue;
            }
            $key = [$d, self::rank($c->side, $dir)];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $n];
            }
        }

        return $best[1] ?? null;
    }

    private function canStep(Hex $from, Hex $to): bool
    {
        return $this->map->isPassable($to) && ! $this->map->hasWall($from, $to);
    }

    /**
     * Walking distance from $goal to every tile, around walls and impassable ground, and around every unit but $mover when one
     * is given (without one, units do not block it).
     *
     * @return array<string, int>
     */
    private function walkingDistances(Hex $goal, ?Combatant $mover = null): array
    {
        $dist = [$goal->key() => 0];
        $queue = [$goal];
        for ($i = 0; $i < count($queue); $i++) {
            $hex = $queue[$i];
            foreach ($this->map->grid->neighbors($hex) as $n) {
                if (isset($dist[$n->key()]) || ! $this->canStep($hex, $n)) {
                    continue;
                }
                if ($mover !== null && isset($this->occupied[$n->key()]) && $this->occupied[$n->key()] !== $mover->id) {
                    continue;
                }
                $dist[$n->key()] = $dist[$hex->key()] + 1;
                $queue[] = $n;
            }
        }

        return $dist;
    }

    /** Effects whose amount grows with the unit's stars. Durations, percentages and distances do not. */
    private const SCALES_WITH_STARS = ['damage', 'heal', 'ward', 'dot'];

    private function cast(Combatant $c, Combatant $target, int $t): void
    {
        // an ultimate empties the Energy, bar what a unit with a refund keeps
        $c->energy = min($c->maxEnergy, $c->rules['cast_refund'] ?? 0);
        $ability = $c->ability;
        $target = $this->castTarget($c, $target, $ability);
        $this->events[] = ['t' => $t, 'type' => 'cast', 'id' => $c->id, 'ability' => $ability['name'], 'target' => $target->id, 'energy' => $c->energy];
        foreach ($ability['effects'] as $effect) {
            $type = $effect['type'];
            if ($type === 'dash') {
                $this->dash($c, $target, $t);

                continue;
            }
            if ($type === 'summon') {
                $this->summon($c, $effect, $t);

                continue;
            }
            $amount = intdiv(($effect['amount'] ?? 0) * (in_array($type, self::SCALES_WITH_STARS, true) ? $c->starPct : 100), 100);
            foreach ($this->effectTargets($c, $target, $effect) as $victim) {
                match ($type) {
                    'damage' => $this->hit($c, $victim, $this->damageAmount($c, $victim, $effect, $amount), $t),
                    'heal' => $this->heal($victim, $amount, $t, $c),
                    'ward' => $this->ward($victim, $amount, $t, $c),
                    'push' => $this->displace($c, $victim, $amount, away: true, t: $t),
                    'pull' => $this->displace($c, $victim, $amount, away: false, t: $t),
                    'stun' => $this->status($victim, 'stun', $effect['ticks'], $t),
                    'slow' => $this->status($victim, 'slow', $effect['ticks'], $t, $effect['pct']),
                    'haste' => $this->status($victim, 'haste', $effect['ticks'], $t, $effect['pct']),
                    'taunt' => $this->status($victim, 'taunt', $effect['ticks'], $t),
                    'immune' => $this->status($victim, 'immune', $effect['ticks'], $t),
                    'vamp' => $this->status($victim, 'vamp', $effect['ticks'], $t, $effect['pct']),
                    'buff' => $this->status($victim, 'buff', $effect['ticks'], $t, $effect['pct']),
                    'dot' => $this->burn($c, $victim, $amount, $effect['ticks'], $t),
                    'energy' => $this->giveEnergy($victim, $effect['amount'], $t),
                    'wound' => $this->status($victim, 'wound', $effect['ticks'], $t),
                    'sunder' => $this->status($victim, 'sunder', $effect['ticks'], $t, $effect['pct']),
                };
            }
        }
        if (($c->rules['cast_stun'] ?? 0) > 0 && $target->hp > 0) {
            $this->status($target, 'stun', $c->rules['cast_stun'], $t);
        }
    }

    /**
     * Who the ultimate is aimed at. An area effect goes where it catches the most enemies, an execute at the enemy it
     * would finish; both only among enemies the caster could attack right now. Otherwise at the unit it was fighting.
     *
     * @param  array<string, mixed>  $ability
     */
    private function castTarget(Combatant $c, Combatant $current, array $ability): Combatant
    {
        $radius = 0;
        $execute = null;
        foreach ($ability['effects'] as $effect) {
            if (($effect['to'] ?? '') === 'enemies_near_target') {
                $radius = max($radius, $effect['radius'] ?? 0);
            }
            if (isset($effect['execute'])) {
                $execute = $effect['execute']['below'];
            }
        }
        if ($radius === 0 && $execute === null) {
            return $current;
        }
        $best = null;
        foreach ($this->units as $u) {
            if ($u->side === $c->side || ! $u->alive() || ! $this->canAttack($c, $u)) {
                continue;
            }
            $caught = count(array_filter($this->units, fn (Combatant $v) => $v->side !== $c->side && $v->alive() && $v->hex->distanceTo($u->hex) <= $radius));
            $finish = $execute !== null && $u->hp * 100 < $u->maxHp * $execute ? 1 : 0;
            // most caught, then one it would finish, then the one it already fights, then the nearest, then by position
            $key = [-$caught, -$finish, $u === $current ? 0 : 1, $c->hex->distanceTo($u->hex), ...self::relative($c->side, $u->hex)];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $u];
            }
        }

        return $best[1] ?? $current;
    }

    /** A damage effect, or its bigger "execute" amount when the victim is already low. */
    private function damageAmount(Combatant $caster, Combatant $victim, array $effect, int $normal): int
    {
        $execute = $effect['execute'] ?? null;
        if ($execute !== null && $victim->hp * 100 < $victim->maxHp * $execute['below']) {
            return intdiv($execute['amount'] * $caster->starPct, 100);
        }

        return $normal;
    }

    /**
     * @param  array<string, mixed>  $effect
     * @return list<Combatant>
     */
    private function effectTargets(Combatant $caster, Combatant $target, array $effect): array
    {
        $allies = array_values(array_filter($this->units, fn (Combatant $u) => $u->side === $caster->side && $u->hp > 0 && ! $u->removed));

        return match ($effect['to']) {
            'target' => $target->hp > 0 ? [$target] : [],
            'self' => [$caster],
            'all_allies' => $allies,
            'ally_lowest' => $this->lowestShare($allies, $caster->side),
            'enemies_near_target' => array_values(array_filter($this->units, fn (Combatant $u) => $u->side !== $caster->side && $u->hp > 0 && ! $u->removed && $u->hex->distanceTo($target->hex) <= ($effect['radius'] ?? 0))),
            'enemies_chain' => $this->chain($caster, $target, $effect['jumps'] ?? 0),
        };
    }

    /**
     * The target and then, one after another, the enemy nearest the last one hit (ties by position relative to the side).
     *
     * @return list<Combatant>
     */
    private function chain(Combatant $caster, Combatant $target, int $jumps, int $reach = PHP_INT_MAX): array
    {
        if ($target->hp <= 0) {
            return [];
        }
        $hit = [$target];
        for ($i = 0; $i < $jumps; $i++) {
            $last = $hit[count($hit) - 1];
            $best = null;
            foreach ($this->units as $u) {
                if ($u->side === $caster->side || $u->hp <= 0 || $u->removed || in_array($u, $hit, true) || $last->hex->distanceTo($u->hex) > $reach) {
                    continue;
                }
                $key = [$last->hex->distanceTo($u->hex), ...self::relative($caster->side, $u->hex)];
                if ($best === null || $key < $best[0]) {
                    $best = [$key, $u];
                }
            }
            if ($best === null) {
                break;
            }
            $hit[] = $best[1];
        }

        return $hit;
    }

    /**
     * The ally with the smallest share of its health left (ties go by position, relative to the side).
     *
     * @param  list<Combatant>  $units
     * @return list<Combatant>
     */
    private function lowestShare(array $units, string $side): array
    {
        $best = null;
        foreach ($units as $u) {
            $cmp = $best === null ? -1 : $u->hp * $best->maxHp <=> $best->hp * $u->maxHp;
            if ($best === null || $cmp < 0 || ($cmp === 0 && self::relative($side, $u->hex) < self::relative($side, $best->hex))) {
                $best = $u;
            }
        }

        return $best === null ? [] : [$best];
    }

    /** @return int the health actually taken off the victim */
    private function hit(?Combatant $source, Combatant $victim, int $amount, int $t, bool $armored = true, bool $crit = false): int
    {
        if ($victim->immuneUntil > $t) {
            $amount = 0;
        }
        if ($victim->sunderUntil > $t) {
            $amount += intdiv($amount * $victim->sunderPct, 100);
        }
        if ($armored && $victim->armor > 0) {
            $amount = intdiv($amount * 100, 100 + $victim->armor);
        }
        $guard = $this->auraGuard($victim);
        if ($guard > 0) {
            $amount = intdiv($amount * (100 - $guard), 100);
        }
        $absorbed = min($victim->ward, $amount);
        $victim->ward -= $absorbed;
        $dealt = min($victim->hp, $amount - $absorbed);
        $victim->hp -= $dealt;
        if ($source !== null && $source !== $victim) {
            $victim->lastHitBy = $source->id;
        }
        $event = ['t' => $t, 'type' => 'damage', 'from' => $source?->id, 'id' => $victim->id, 'amount' => $dealt, 'absorbed' => $absorbed, 'hp' => $victim->hp, 'ward' => $victim->ward];
        if ($crit) {
            $event['crit'] = true;
        }
        // being hit charges a unit that builds Energy that way
        if ($dealt > 0 && $victim->hp > 0 && $victim->energyPerHit > 0 && $victim->maxEnergy > 0) {
            $victim->energy = min($victim->maxEnergy, $victim->energy + $victim->energyPerHit);
            $event['energy'] = $victim->energy;
        }
        $this->events[] = $event;
        if ($source !== null && $dealt > 0 && $source->vampUntil > $t && $source->hp > 0) {
            $this->heal($source, intdiv($dealt * $source->vampPct, 100), $t);
        }
        // a unit with a last-ditch shield raises it the first time it drops below half health
        $low = $victim->rules['low_ward_pct'] ?? 0;
        if ($low > 0 && ! $victim->lowWardUsed && $victim->hp > 0 && $victim->hp * 2 <= $victim->maxHp) {
            $victim->lowWardUsed = true;
            $this->ward($victim, intdiv($victim->maxHp * $low, 100), $t);
        }

        return $dealt;
    }

    /** The biggest "adjacent allies take less damage" among the living allies standing next to a unit. */
    private function auraGuard(Combatant $victim): int
    {
        $best = 0;
        foreach ($this->units as $u) {
            if ($u !== $victim && $u->side === $victim->side && $u->alive() && ($u->rules['aura_guard_pct'] ?? 0) > $best && $u->hex->distanceTo($victim->hex) <= 1) {
                $best = $u->rules['aura_guard_pct'];
            }
        }

        return min(60, $best);
    }

    /** A roll from 0 to 99 that depends only on the fight's seed, who is rolling and how many attacks it has made. */
    private function roll(Combatant $c): int
    {
        return crc32($this->seed.'|'.$c->critKey.'|'.$c->attacks) % 100;
    }

    /** One basic attack: its kind, a crit if it rolls one, and everything the attacker's rules hang on it. */
    private function strike(Combatant $c, Combatant $target, int $t): void
    {
        $c->attacks++;
        $kind = $c->attackKind;
        // an attack can miss a unit that evades: rolled from the seed like a crit
        $evade = $target->rules['evade_pct'] ?? 0;
        if ($evade > 0 && crc32($this->seed.'|evade|'.$target->critKey.'|'.$target->faced++) % 100 < $evade) {
            $this->events[] = ['t' => $t, 'type' => 'damage', 'from' => $c->id, 'id' => $target->id, 'amount' => 0, 'absorbed' => 0, 'hp' => $target->hp, 'ward' => $target->ward, 'evade' => true];

            return;
        }
        $amount = $c->attackAt($t);
        if ($kind['kind'] === 'heavy' && $c->attacks % max(1, $kind['every']) === 0) {
            $amount = intdiv($amount * $kind['pct'], 100);
        }
        $bonus = $c->rules['wounded_bonus_pct'] ?? 0;
        if ($bonus > 0 && $target->hp * 2 < $target->maxHp) {
            $amount += intdiv($amount * $bonus, 100);
        }
        $guard = $target->rules['melee_guard'] ?? 0;
        if ($guard > 0 && $c->range === 1) {
            $amount = intdiv($amount * (100 - min(80, $guard)), 100);
        }
        $crit = ($c->attacks === 1 && ($c->rules['opening_crit'] ?? 0) > 0) || ($c->critPct > 0 && $this->roll($c) < $c->critPct);
        if ($crit) {
            $amount = intdiv($amount * $c->critDmgPct, 100);
            $this->events[$this->attackEvent]['crit'] = true;
        }
        $dealt = match ($kind['kind']) {
            'chain' => $this->strikeAll($c, $this->chain($c, $target, $kind['jumps'], 2), fn (int $i) => max(10, 100 - $kind['falloff_pct'] * $i), $amount, $t, $crit),
            'volley' => $this->strikeAll($c, $this->volleyTargets($c, $target, $kind['shots']), fn () => $kind['pct'], $amount, $t, $crit),
            default => $this->hit($c, $target, $amount, $t, crit: $crit),
        };
        if (in_array($kind['kind'], ['normal', 'heavy', 'mark'], true)) {
            $this->aroundTarget($c, $target, $amount, $t);
        }
        if ($kind['kind'] === 'mark' && $target->hp > 0) {
            $this->status($target, $kind['status'], $kind['ticks'], $t, $kind['pct']);
        }
        $wound = $c->rules['wound_on_hit'] ?? 0;
        if ($wound > 0 && $target->hp > 0) {
            $this->status($target, 'wound', $wound, $t);
        }
        $steal = $c->rules['lifesteal_pct'] ?? 0;
        if ($steal > 0 && $dealt > 0 && $c->hp > 0) {
            $this->heal($c, intdiv($dealt * $steal, 100), $t);
        }
        $thorns = $target->rules['thorns_pct'] ?? 0;
        if ($thorns > 0 && $c->range === 1 && $dealt > 0 && $c->hp > 0) {
            $this->hit($target, $c, intdiv($dealt * $thorns, 100), $t, armored: false);
        }
        if ($target->hp <= 0) {
            $c->killPct += $c->rules['kill_attack_pct'] ?? 0;
        }
    }

    /**
     * Hit each of the targets for a share of the amount (the share by its place in the list); the first is the main one.
     *
     * @param  list<Combatant>  $targets
     * @param  callable(int): int  $share
     * @return int the health taken off the main target
     */
    private function strikeAll(Combatant $c, array $targets, callable $share, int $amount, int $t, bool $crit): int
    {
        $main = 0;
        foreach ($targets as $i => $victim) {
            $dealt = $this->hit($c, $victim, intdiv($amount * $share($i), 100), $t, crit: $crit);
            $main = $i === 0 ? $dealt : $main;
        }

        return $main;
    }

    /** The target and up to $shots - 1 more enemies the attacker could shoot right now, nearest first. @return list<Combatant> */
    private function volleyTargets(Combatant $c, Combatant $target, int $shots): array
    {
        $others = array_values(array_filter($this->units, fn (Combatant $u) => $u !== $target && $u->side !== $c->side && $u->alive() && $this->canAttack($c, $u)));
        usort($others, fn (Combatant $x, Combatant $y) => [$c->hex->distanceTo($x->hex), ...self::relative($c->side, $x->hex)] <=> [$c->hex->distanceTo($y->hex), ...self::relative($c->side, $y->hex)]);

        return [$target, ...array_slice($others, 0, max(0, $shots - 1))];
    }

    /** Splash and pierce rules: a share of the hit for the enemies beside the target, or only those behind it. */
    private function aroundTarget(Combatant $c, Combatant $target, int $amount, int $t): void
    {
        $splash = $c->rules['splash_pct'] ?? 0;
        $pierce = $c->rules['pierce_pct'] ?? 0;
        if ($splash === 0 && $pierce === 0) {
            return;
        }
        foreach ($this->units as $other) {
            if ($other === $target || $other->side === $c->side || ! $other->alive() || $other->hex->distanceTo($target->hex) !== 1) {
                continue;
            }
            // splash hits everything beside the target; a pierce only what stands behind it (farther from the attacker)
            $behind = $other->hex->distanceTo($c->hex) > $target->hex->distanceTo($c->hex);
            $pct = max($splash, $behind ? $pierce : 0);
            if ($pct > 0) {
                $this->hit($c, $other, intdiv($amount * $pct, 100), $t);
            }
        }
    }

    /** The ally a supporting attack is for, or null when the unit attacks normally (not that kind, or nobody needs it). */
    private function allyFor(Combatant $c, string $kind): ?Combatant
    {
        if (! in_array($kind, ['heal_ally', 'ward_ally', 'charge_ally'], true)) {
            return null;
        }
        $best = null;
        foreach ($this->units as $u) {
            if ($u === $c || $u->side !== $c->side || ! $u->alive() || $c->hex->distanceTo($u->hex) > $c->range) {
                continue;
            }
            [$wanted, $need] = match ($kind) {
                'heal_ally' => [$u->hp < $u->maxHp, $u->hp * 1000 / $u->maxHp],
                'ward_ally' => [$u->ward * 4 < $u->maxHp, $u->hp * 1000 / $u->maxHp],
                // the ally closest to casting gets the Energy
                'charge_ally' => [$u->maxEnergy > 0 && $u->energy < $u->maxEnergy, -1000 * $u->energy / max(1, $u->maxEnergy)],
            };
            if (! $wanted) {
                continue;
            }
            $key = [$need, ...self::relative($c->side, $u->hex)];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $u];
            }
        }

        return $best[1] ?? null;
    }

    /** A supporting attack: heal, shield or charge an ally. */
    private function support(Combatant $c, Combatant $ally, int $t): void
    {
        $c->attacks++;
        $kind = $c->attackKind;
        match ($kind['kind']) {
            'heal_ally' => $this->heal($ally, intdiv($c->attackAt($t) * $kind['pct'], 100), $t, $c),
            'ward_ally' => $this->ward($ally, intdiv($c->attackAt($t) * $kind['pct'], 100), $t, $c),
            'charge_ally' => $this->giveEnergy($ally, $kind['amount'], $t),
        };
    }

    /** How much a unit is slowed by enemies near it that slow what is around them (the biggest, not the sum). */
    private function slowAura(Combatant $c): int
    {
        $best = 0;
        foreach ($this->units as $u) {
            $pct = $u->rules['slow_aura_pct'] ?? 0;
            if ($pct > $best && $u->side !== $c->side && $u->alive() && $u->hex->distanceTo($c->hex) <= 2) {
                $best = $pct;
            }
        }

        return min(60, $best);
    }

    /** Attack speed from a crowd of friends, for units whose rules ask for it. */
    private function swarmBonus(Combatant $c): int
    {
        $per = $c->rules['swarm_pct'] ?? 0;
        if ($per === 0) {
            return 0;
        }
        $friends = count(array_filter($this->units, fn (Combatant $u) => $u !== $c && $u->side === $c->side && $u->alive()));

        return $per * $friends;
    }

    /** @param  ?Combatant  $source  who gets the credit when it is not the unit itself (recorded as `from`) */
    private function heal(Combatant $victim, int $amount, int $t, ?Combatant $source = null): void
    {
        if ($victim->woundUntil > $t) {
            $amount = intdiv($amount, 2);
        }
        $healed = min($amount, $victim->maxHp - $victim->hp);
        $victim->hp += $healed;
        $event = ['t' => $t, 'type' => 'heal', 'id' => $victim->id, 'amount' => $healed, 'hp' => $victim->hp];
        if ($source !== null && $source !== $victim) {
            $event['from'] = $source->id;
        }
        $this->events[] = $event;
    }

    private function ward(Combatant $victim, int $amount, int $t, ?Combatant $source = null): void
    {
        $victim->ward += $amount;
        $event = ['t' => $t, 'type' => 'ward', 'id' => $victim->id, 'amount' => $amount, 'ward' => $victim->ward];
        if ($source !== null && $source !== $victim) {
            $event['from'] = $source->id;
        }
        $this->events[] = $event;
    }

    /** Move a unit up to $tiles tiles directly away from, or toward, the caster. It stops at anything in the way. */
    private function displace(Combatant $caster, Combatant $victim, int $tiles, bool $away, int $t): void
    {
        $from = $victim->hex;
        for ($i = 0; $i < $tiles; $i++) {
            $now = $victim->hex->distanceTo($caster->hex);
            $best = null;
            foreach (range(0, 5) as $dir) {
                $n = $victim->hex->neighbor($dir);
                if (! $this->map->grid->contains($n) || ! $this->canStep($victim->hex, $n) || isset($this->occupied[$n->key()])) {
                    continue;
                }
                $d = $n->distanceTo($caster->hex);
                if ($away ? $d <= $now : $d >= $now) {
                    continue;
                }
                $key = [$away ? -$d : $d, self::rank($caster->side, $dir)];
                if ($best === null || $key < $best[0]) {
                    $best = [$key, $n];
                }
            }
            if ($best === null) {
                break;
            }
            unset($this->occupied[$victim->hex->key()]);
            $victim->hex = $best[1];
            $this->occupied[$victim->hex->key()] = $victim->id;
        }
        if (! $from->equals($victim->hex)) {
            $this->events[] = ['t' => $t, 'type' => 'displace', 'id' => $victim->id, 'from' => $from->key(), 'to' => $victim->hex->key()];
        }
    }

    /** Before the first tick: shields and leaps that the rules promise. Leapers go in order of their place on their own side, so mirrored boards leap alike. */
    private function opening(): void
    {
        foreach ($this->units as $c) {
            $ward = $c->rules['opening_ward_pct'] ?? 0;
            if ($ward > 0) {
                $this->ward($c, intdiv($c->maxHp * $ward, 100), 0);
            }
        }
        foreach ($this->units as $c) {
            $haste = $c->rules['opening_haste'] ?? 0;
            if ($haste > 0) {
                $this->status($c, 'haste', 50, 0, $haste);
            }
        }
        foreach ($this->units as $c) {
            $stun = $c->rules['opening_stun'] ?? 0;
            if ($stun > 0) {
                $this->status($c, 'stun', $stun, 0);
            }
        }
        // a unit that pushes shoves the enemy nearest it back before anything moves
        foreach ($this->units as $c) {
            $push = $c->rules['opening_push'] ?? 0;
            if ($push <= 0) {
                continue;
            }
            $near = null;
            foreach ($this->units as $other) {
                if ($other->side !== $c->side && $other->alive() && ($near === null || $c->hex->distanceTo($other->hex) < $c->hex->distanceTo($near->hex))) {
                    $near = $other;
                }
            }
            if ($near !== null) {
                $this->displace($c, $near, $push, away: true, t: 0);
            }
        }
        $leapers = array_values(array_filter($this->units, fn (Combatant $c) => ($c->rules['leap'] ?? 0) > 0));
        usort($leapers, fn (Combatant $x, Combatant $y) => [self::relative($x->side, $x->hex), $x->side] <=> [self::relative($y->side, $y->hex), $y->side]);
        foreach ($leapers as $c) {
            $back = null;
            foreach ($this->units as $other) {
                if ($other->side === $c->side || ! $other->alive()) {
                    continue;
                }
                $rel = self::relative($c->side, $other->hex);
                $key = [$rel[1], $rel[0]];
                if ($back === null || $key < $back[0]) {
                    $back = [$key, $other];
                }
            }
            if ($back !== null) {
                $this->dash($c, $back[1], 0);
                $c->target = $back[1]->id;
            }
        }
    }

    /** Once a second, every unit gains the Energy its definition trickles in. */
    private function trickleEnergy(int $t): void
    {
        foreach ($this->units as $c) {
            $aura = $c->rules['aura_energy'] ?? 0;
            if ($aura > 0 && $c->alive()) {
                foreach ($this->units as $ally) {
                    if ($ally !== $c && $ally->side === $c->side && $ally->alive() && $ally->hex->distanceTo($c->hex) <= 1 && $ally->energy < $ally->maxEnergy) {
                        $this->giveEnergy($ally, $aura, $t);
                    }
                }
            }
        }
        foreach ($this->units as $c) {
            if ($c->alive() && $c->energyPerSecond > 0 && $c->maxEnergy > 0 && $c->energy < $c->maxEnergy) {
                $c->energy = min($c->maxEnergy, $c->energy + $c->energyPerSecond);
                $this->events[] = ['t' => $t, 'type' => 'energy', 'id' => $c->id, 'energy' => $c->energy];
            }
        }
    }

    /** Once a second, units that heal themselves over time do. */
    private function regenerate(int $t): void
    {
        foreach ($this->units as $c) {
            $pm = $c->rules['regen_pm'] ?? 0;
            if ($pm > 0 && $c->alive() && $c->hp < $c->maxHp) {
                $this->heal($c, intdiv($c->maxHp * $pm, 1000), $t);
            }
        }
    }

    /** A timed effect on a unit. Timed effects last a number of ticks (ten to a second); a newer one of the same kind replaces an older one. */
    private function status(Combatant $victim, string $kind, int $ticks, int $t, int $pct = 0): void
    {
        $until = $t + $ticks;
        match ($kind) {
            'stun' => $victim->stunUntil = max($victim->stunUntil, $until),
            'slow' => [$victim->speedPct, $victim->speedUntil] = [-min(75, $pct), $until],
            'haste' => [$victim->speedPct, $victim->speedUntil] = [min(200, $pct), $until],
            'taunt' => $victim->tauntUntil = max($victim->tauntUntil, $until),
            'immune' => $victim->immuneUntil = max($victim->immuneUntil, $until),
            'vamp' => [$victim->vampPct, $victim->vampUntil] = [$pct, $until],
            'buff' => [$victim->buffPct, $victim->buffUntil] = [$pct, $until],
            'wound' => $victim->woundUntil = max($victim->woundUntil, $until),
            'sunder' => [$victim->sunderPct, $victim->sunderUntil] = [$pct, $until],
        };
        $this->events[] = ['t' => $t, 'type' => 'status', 'id' => $victim->id, 'kind' => $kind, 'ticks' => $ticks, 'pct' => $pct];
    }

    /** Damage over time: a hit of $amount every second for $ticks ticks. */
    private function burn(Combatant $source, Combatant $victim, int $amount, int $ticks, int $t): void
    {
        $victim->dots[] = ['amount' => $amount, 'next' => $t + 10, 'until' => $t + $ticks, 'from' => $source->id];
        $this->events[] = ['t' => $t, 'type' => 'status', 'id' => $victim->id, 'kind' => 'burn', 'ticks' => $ticks, 'pct' => 0];
    }

    /** Once a second, every damage over time on the board bites. */
    private function tickDots(int $t): void
    {
        foreach ($this->units as $c) {
            if (! $c->alive() || $c->dots === []) {
                continue;
            }
            foreach ($c->dots as $i => $dot) {
                if ($dot['next'] <= $t && $c->alive()) {
                    $this->hit($this->units[$dot['from']], $c, $dot['amount'], $t, armored: false);
                    $c->dots[$i]['next'] += 10;
                }
            }
            $c->dots = array_values(array_filter($c->dots, fn (array $d) => $d['until'] > $t));
        }
    }

    /** Add Energy to a unit, or take it away with a negative amount. */
    private function giveEnergy(Combatant $victim, int $amount, int $t): void
    {
        if ($victim->maxEnergy === 0) {
            return;
        }
        $victim->energy = max(0, min($victim->maxEnergy, $victim->energy + $amount));
        $this->events[] = ['t' => $t, 'type' => 'energy', 'id' => $victim->id, 'energy' => $victim->energy];
    }

    /** The caster leaps to the free tile beside its target nearest to where it stands. */
    private function dash(Combatant $caster, Combatant $target, int $t): void
    {
        if ($caster->hex->distanceTo($target->hex) <= 1) {
            return;
        }
        $best = null;
        foreach (range(0, 5) as $dir) {
            $n = $target->hex->neighbor($dir);
            if (! $this->map->grid->contains($n) || ! $this->map->isPassable($n) || isset($this->occupied[$n->key()]) || $this->map->hasWall($n, $target->hex)) {
                continue;
            }
            $key = [$caster->hex->distanceTo($n), self::rank($caster->side, $dir)];
            if ($best === null || $key < $best[0]) {
                $best = [$key, $n];
            }
        }
        if ($best === null) {
            return;
        }
        $from = $caster->hex;
        unset($this->occupied[$from->key()]);
        $caster->hex = $best[1];
        $this->occupied[$caster->hex->key()] = $caster->id;
        $this->events[] = ['t' => $t, 'type' => 'displace', 'id' => $caster->id, 'from' => $from->key(), 'to' => $caster->hex->key()];
    }

    /** Every unit standing on the Reactor Core charges a little. */
    private function coreEnergy(int $t): void
    {
        foreach ($this->units as $c) {
            if ($c->alive() && $c->maxEnergy > 0 && $this->map->terrainAt($c->hex) === Terrain::ReactorCore && $c->energy < $c->maxEnergy) {
                $c->energy = min($c->maxEnergy, $c->energy + self::CORE_ENERGY);
                $this->events[] = ['t' => $t, 'type' => 'energy', 'id' => $c->id, 'energy' => $c->energy];
            }
        }
    }

    /** From tick 300 everything on the board takes more damage every second, so no fight can stall. */
    private function suddenDeath(int $t): void
    {
        $amount = 20 * (intdiv($t - self::SUDDEN_DEATH_FROM, 10) + 1);
        foreach ($this->units as $c) {
            if ($c->alive()) {
                $this->hit(null, $c, $amount, $t, armored: false);
            }
        }
    }

    /**
     * Calls units onto the free tiles nearest the caster (nearest first, then towards the enemy). Their health and attack grow
     * with the caster's stars like an ultimate's damage does.
     *
     * @param  array<string, mixed>  $effect
     */
    private function summon(Combatant $c, array $effect, int $t): void
    {
        $free = array_filter($c->hex->within(3), fn (Hex $h) => $this->map->grid->contains($h) && $this->map->isPassable($h) && ! isset($this->occupied[$h->key()]));
        usort($free, fn (Hex $x, Hex $y) => [$c->hex->distanceTo($x), ...self::relative($c->side, $x)] <=> [$c->hex->distanceTo($y), ...self::relative($c->side, $y)]);
        // an Engineer calls in more, and stronger, help
        $strong = 100 + ($c->rules['summon_pct'] ?? 0);
        foreach (array_slice($free, 0, $effect['count'] + ($c->rules['summon_extra'] ?? 0)) as $hex) {
            $id = max(array_keys($this->units)) + 1; // not count(): ids stay unique even if units are ever removed
            $hp = max(1, intdiv($effect['hp'] * $c->starPct * $strong, 10000));
            $unit = new Combatant(
                $id, $c->side, $effect['kind'], 1, $hex, $hp,
                intdiv($effect['attack'] * $c->starPct * $strong, 10000), $effect['range'], max(1, $effect['attack_interval']), $effect['move_interval'],
                0, 0, null, 100, 0, armor: $effect['armor'],
            );
            $unit->summoned = true;
            $unit->expires = $effect['lifetime'] > 0 ? $t + $effect['lifetime'] : 0;
            $unit->critKey = 'summon|'.$id;
            $unit->nextAct = $t + 1;
            $this->units[$id] = $unit;
            $this->occupied[$hex->key()] = $id;
            $this->events[] = ['t' => $t, 'type' => 'spawn', 'id' => $id, 'side' => $c->side, 'unit' => $effect['kind'], 'star' => 1, 'hex' => $hex->key(), 'max_hp' => $hp, 'from' => $c->id];
        }
    }

    /** Summoned units that have stayed their time leave. */
    private function expire(int $t): void
    {
        foreach ($this->units as $c) {
            if ($c->summoned && $c->expires > 0 && $t >= $c->expires && $c->hp > 0) {
                $c->hp = 0;
            }
        }
    }

    private function removeDead(int $t): void
    {
        foreach ($this->units as $c) {
            if ($c->hp <= 0 && ! $c->removed && ! $c->revived && ($c->rules['revive_pct'] ?? 0) > 0) {
                // rises once, with a share of its health, and keeps fighting
                $c->revived = true;
                $c->hp = max(1, intdiv($c->maxHp * min(100, $c->rules['revive_pct']), 100));
                $c->ward = 0;
                $c->dots = [];
                $this->events[] = ['t' => $t, 'type' => 'heal', 'id' => $c->id, 'amount' => $c->hp, 'hp' => $c->hp, 'revive' => true];

                continue;
            }
            if ($c->hp <= 0 && ! $c->removed) {
                $c->removed = true;
                unset($this->occupied[$c->hex->key()]);
                $death = ['t' => $t, 'type' => 'death', 'id' => $c->id];
                if ($c->lastHitBy !== null) {
                    $death['by'] = $c->lastHitBy; // who dealt the last blow (the log credits the kill)
                }
                $this->events[] = $death;
            }
        }
    }
}
