<?php

namespace App\Game\Gauntlet\Battle;

use App\Game\Board\HexMap;
use App\Game\Board\Terrain;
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

    public const CORE_MANA = 5;

    private const STAR_PCT = [1 => 100, 2 => 180, 3 => 320];

    /** @var array<int, Combatant> */
    private array $units = [];

    /** @var array<string, int> hex key => unit id of whoever stands there */
    private array $occupied = [];

    /** @var list<array<string, mixed>> */
    private array $events = [];

    /** @var list<array<string, mixed>> every unit as the fight began */
    private array $initial = [];

    private function __construct(private readonly HexMap $map, private readonly UnitRegistry $registry) {}

    /**
     * @param  list<array{unit: string, hex: string, star?: int}>  $a  side A's board
     * @param  list<array{unit: string, hex: string, star?: int}>  $b
     */
    public static function run(HexMap $map, array $a, array $b, ?UnitRegistry $registry = null): BattleResult
    {
        $battle = new self($map, $registry ?? UnitRegistry::default());
        $battle->setup('a', $a);
        $battle->setup('b', $b);

        return $battle->fight();
    }

    /** @param  list<array{unit: string, hex: string, star?: int, bonus?: array<string, int>}>  $board */
    private function setup(string $side, array $board): void
    {
        $buffs = $this->traitBuffs($board);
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
            $carried = array_fill_keys(['hp_pct', 'attack_pct', 'attack_speed_pct'], 0);
            // buffs from outside the board's traits, such as a Commander's
            foreach ($placed['bonus'] ?? [] as $key => $amount) {
                $carried[$key] += $amount;
            }
            foreach ($def['traits'] as $trait) {
                foreach ($buffs[$trait] ?? [] as $key => $amount) {
                    $carried[$key] += $amount;
                }
            }
            $s = $def['stats'];
            $id = count($this->units) + 1;
            $this->units[$id] = new Combatant(
                $id, $side, $def['id'], $star, $hex,
                intdiv($s['hp'] * $starPct * (100 + $carried['hp_pct']), 10000),
                intdiv($s['attack'] * $starPct * (100 + $carried['attack_pct']), 10000),
                $s['range'],
                max(1, intdiv($s['attack_interval'] * 100, 100 + $carried['attack_speed_pct'])),
                $s['move_interval'],
                $def['mana']['max'] ?? 0,
                $def['mana']['per_attack'] ?? 0,
                $def['ability'] ?? null,
                $starPct,
                $def['mana']['start'] ?? 0,
            );
            $this->occupied[$hex->key()] = $id;
            $unit = $this->units[$id];
            $this->initial[] = ['id' => $id, 'side' => $side, 'unit' => $unit->unit, 'star' => $star, 'hex' => $hex->key(), 'max_hp' => $unit->maxHp, 'max_mana' => $unit->maxMana, 'mana' => $unit->mana];
        }
    }

    /**
     * The buffs each trait gives the units that carry it: its best tier reached by distinct unit ids on the board.
     *
     * @param  list<array{unit: string, hex: string, star?: int}>  $board
     * @return array<string, array<string, int>>
     */
    private function traitBuffs(array $board): array
    {
        $distinct = [];
        foreach ($board as $placed) {
            foreach ($this->registry->unit($placed['unit'])['traits'] as $trait) {
                $distinct[$trait][$placed['unit']] = true;
            }
        }
        $out = [];
        foreach ($distinct as $trait => $ids) {
            $reached = [];
            foreach ($this->registry->trait($trait)['tiers'] as $tier) {
                if (count($ids) >= $tier['count']) {
                    $reached = $tier['buffs'];
                }
            }
            if ($reached !== []) {
                $out[$trait] = $reached;
            }
        }

        return $out;
    }

    private function fight(): BattleResult
    {
        $ticks = 0;
        for ($t = 0; $t < self::MAX_TICKS; $t++) {
            $ticks = $t;
            $this->tick($t);
            if ($t % 10 === 0) {
                $this->coreMana($t);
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
            if ($c->alive() && $c->side === $winner) {
                $survivors[] = ['id' => $c->id, 'unit' => $c->unit, 'star' => $c->star, 'hp' => $c->hp];
            }
        }

        return new BattleResult($winner, $ticks, $survivors, $this->events, $this->initial);
    }

    private function sideAlive(string $side): int
    {
        return count(array_filter($this->units, fn (Combatant $c) => $c->side === $side && $c->alive()));
    }

    /** At the tick limit: whoever has the larger share of their starting health left, else a draw. */
    private function healthLeader(): string
    {
        $share = ['a' => [0, 0], 'b' => [0, 0]];
        foreach ($this->units as $c) {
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
     * carried out: casts, then attacks, then moves. Nobody reacts to a move made in the same tick.
     */
    private function tick(int $t): void
    {
        $order = array_keys($this->units);
        if ($t % 2 === 1) {
            $order = array_reverse($order);
        }
        $intents = [];
        foreach ($order as $id) {
            $c = $this->units[$id];
            if (! $c->removed && $c->nextAct <= $t) {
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
        $target = $this->pickTarget($c);
        if ($target === null) {
            return ['kind' => 'wait', 'target' => null, 'step' => null];
        }
        if ($this->canAttack($c, $target)) {
            $ready = $c->ability !== null && $c->maxMana > 0 && $c->mana >= $c->maxMana;

            return ['kind' => $ready ? 'cast' : 'attack', 'target' => $target, 'step' => null];
        }
        $step = $this->stepToward($c, $target);

        return $step === null ? ['kind' => 'wait', 'target' => $target, 'step' => null] : ['kind' => 'move', 'target' => $target, 'step' => $step];
    }

    private function carryOut(Combatant $c, Combatant $target, string $kind, int $t): void
    {
        if ($kind === 'cast') {
            $this->cast($c, $target, $t);
        } else {
            $this->events[] = ['t' => $t, 'type' => 'attack', 'id' => $c->id, 'target' => $target->id];
            $attackAt = array_key_last($this->events);
            $this->hit($c, $target, $c->attack, $t);
            $c->mana = min($c->maxMana, $c->mana + $c->manaPerAttack);
            $this->events[$attackAt]['mana'] = $c->mana;
        }
        $c->nextAct = $t + $c->attackInterval;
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
                $c->nextAct = $t + $c->moveInterval * $this->map->terrainAt($step)->moveCost();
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

    /** The free neighbouring tile that is closest to the target by walking, or null when there is none better. */
    private function stepToward(Combatant $c, Combatant $target): ?Hex
    {
        $dist = $this->walkingDistances($target->hex);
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
     * Walking distance from $goal to every tile, around walls and impassable ground. Units do not block it.
     *
     * @return array<string, int>
     */
    private function walkingDistances(Hex $goal): array
    {
        $dist = [$goal->key() => 0];
        $queue = [$goal];
        for ($i = 0; $i < count($queue); $i++) {
            $hex = $queue[$i];
            foreach ($this->map->grid->neighbors($hex) as $n) {
                if (isset($dist[$n->key()]) || ! $this->canStep($hex, $n)) {
                    continue;
                }
                $dist[$n->key()] = $dist[$hex->key()] + 1;
                $queue[] = $n;
            }
        }

        return $dist;
    }

    private function cast(Combatant $c, Combatant $target, int $t): void
    {
        $c->mana = 0;
        $ability = $c->ability;
        $this->events[] = ['t' => $t, 'type' => 'cast', 'id' => $c->id, 'ability' => $ability['name'], 'target' => $target->id, 'mana' => 0];
        foreach ($ability['effects'] as $effect) {
            $amount = intdiv($effect['amount'] * ($effect['type'] === 'push' || $effect['type'] === 'pull' ? 100 : $c->starPct), 100);
            foreach ($this->effectTargets($c, $target, $effect) as $victim) {
                match ($effect['type']) {
                    'damage' => $this->hit($c, $victim, $amount, $t),
                    'heal' => $this->heal($victim, $amount, $t),
                    'ward' => $this->ward($victim, $amount, $t),
                    'push' => $this->displace($c, $victim, $amount, away: true, t: $t),
                    'pull' => $this->displace($c, $victim, $amount, away: false, t: $t),
                };
            }
        }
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
        };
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

    private function hit(?Combatant $source, Combatant $victim, int $amount, int $t): void
    {
        $absorbed = min($victim->ward, $amount);
        $victim->ward -= $absorbed;
        $dealt = min($victim->hp, $amount - $absorbed);
        $victim->hp -= $dealt;
        $this->events[] = ['t' => $t, 'type' => 'damage', 'from' => $source?->id, 'id' => $victim->id, 'amount' => $dealt, 'absorbed' => $absorbed, 'hp' => $victim->hp, 'ward' => $victim->ward];
    }

    private function heal(Combatant $victim, int $amount, int $t): void
    {
        $healed = min($amount, $victim->maxHp - $victim->hp);
        $victim->hp += $healed;
        $this->events[] = ['t' => $t, 'type' => 'heal', 'id' => $victim->id, 'amount' => $healed, 'hp' => $victim->hp];
    }

    private function ward(Combatant $victim, int $amount, int $t): void
    {
        $victim->ward += $amount;
        $this->events[] = ['t' => $t, 'type' => 'ward', 'id' => $victim->id, 'amount' => $amount, 'ward' => $victim->ward];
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

    /** Every unit standing on the Reactor Core charges a little. */
    private function coreMana(int $t): void
    {
        foreach ($this->units as $c) {
            if ($c->alive() && $c->maxMana > 0 && $this->map->terrainAt($c->hex) === Terrain::ReactorCore && $c->mana < $c->maxMana) {
                $c->mana = min($c->maxMana, $c->mana + self::CORE_MANA);
                $this->events[] = ['t' => $t, 'type' => 'mana', 'id' => $c->id, 'mana' => $c->mana];
            }
        }
    }

    /** From tick 300 everything on the board takes more damage every second, so no fight can stall. */
    private function suddenDeath(int $t): void
    {
        $amount = 20 * (intdiv($t - self::SUDDEN_DEATH_FROM, 10) + 1);
        foreach ($this->units as $c) {
            if ($c->alive()) {
                $this->hit(null, $c, $amount, $t);
            }
        }
    }

    private function removeDead(int $t): void
    {
        foreach ($this->units as $c) {
            if ($c->hp <= 0 && ! $c->removed) {
                $c->removed = true;
                unset($this->occupied[$c->hex->key()]);
                $this->events[] = ['t' => $t, 'type' => 'death', 'id' => $c->id];
            }
        }
    }
}
