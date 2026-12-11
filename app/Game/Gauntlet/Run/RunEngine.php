<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Board\HexMap;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Battle\BattleResult;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/**
 * One solo run: a shop phase, a fight against the round's opponent, damage, and on to the next round, until the player
 * is out of health or has lasted every round. One player, so it is always seat 1's move.
 *
 * Every random choice is a pure function of the seed and a count of draws made, so the whole run is plain data.
 */
final class RunEngine implements GameEngine
{
    public const SEAT = 1;

    public int $draws = 0;

    public int $round = 1;

    public int $hp = Rules::START_HP;

    public int $gold = Rules::START_GOLD;

    public int $level = Rules::START_LEVEL;

    public int $xp = 0;

    /** Wins in a row (positive) or losses in a row (negative). */
    public int $streak = 0;

    /** @var list<?string> unit ids on offer, null where one was bought */
    public array $shop = [];

    /** @var list<?array{unit: string, star: int}> */
    public array $bench;

    /** @var array<string, array{unit: string, star: int}> tile key => unit, on the player's half */
    public array $board = [];

    /** @var list<string> edge keys of the walls the player has put up */
    public array $walls = [];

    /** @var ?array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>, taken: array<string, int>} */
    public ?array $opponent = null;

    /** @var 'shop'|'won'|'lost' */
    public string $status = 'shop';

    /** The Commander, Coach and Sponsor this run chose, or null for a plain run. @var ?array{commander: string, coach: string, sponsor: string} */
    public ?array $picks = null;

    /** @var list<string> relic ids the run holds */
    public array $relics = [];

    /** @var ?list<string> relics on offer after a boss, until one is taken (or the gold instead) */
    public ?array $offer = null;

    /** Rerolls the Coach still gives this round. */
    public int $freeRerolls = 0;

    /** Test fights the Coach still allows this round. */
    public int $rehearsalsLeft = 0;

    private static ?Picks $catalogue = null;

    /** Events for the site's own records (a snapshot for the ghosts): sent to no player and kept out of the log. */
    public const SERVICE = 0;

    private ?OpponentSource $source = null;

    /** @var list<array{round: int, winner: string, damage: int, hp: int, opponent: string, units: list<string>, power?: int, starred?: int, enemy_power?: int}> */
    public array $history = [];

    private function __construct(public readonly int $seed, private Pool $pool, private readonly UnitRegistry $registry)
    {
        $this->bench = array_fill(0, Rules::BENCH_SIZE, null);
    }

    /** @param  ?array{commander: string, coach: string, sponsor: string}  $picks */
    public static function start(int $seed, ?UnitRegistry $registry = null, ?array $picks = null, ?OpponentSource $source = null): self
    {
        $registry ??= UnitRegistry::default();
        $run = new self($seed, Pool::full($registry), $registry);
        $run->source = $source;
        if ($picks !== null) {
            $run->choose($picks);
        }
        $run->beginRound();

        return $run;
    }

    // --- the Commander, Coach and Sponsor ------------------------------------------------------------------------

    /** @param  array{commander: string, coach: string, sponsor: string}  $picks */
    private function choose(array $picks): void
    {
        $catalogue = $this->catalogue();
        $commander = $catalogue->find('commanders', (string) ($picks['commander'] ?? ''));
        $catalogue->find('coaches', (string) ($picks['coach'] ?? ''));
        $catalogue->find('sponsors', (string) ($picks['sponsor'] ?? ''));
        $this->picks = ['commander' => $picks['commander'], 'coach' => $picks['coach'], 'sponsor' => $picks['sponsor']];
        $this->gold += $this->effect('start_gold');

        // the Commander brings the cheapest unit of its theme
        $own = array_values(array_filter($this->registry->units(), fn (array $u) => $u['theme'] === $commander['id']));
        usort($own, fn (array $a, array $b) => [$a['tier'], $a['id']] <=> [$b['tier'], $b['id']]);
        if ($own !== [] && $this->pool->take($own[0]['id']) > 0) {
            $this->bench[0] = ['unit' => $own[0]['id'], 'star' => 1];
        }
    }

    public function catalogue(): Picks
    {
        return self::$catalogue ??= Picks::default($this->registry);
    }

    /** What the Coach and Sponsor add up to for one effect. */
    public function effect(string $key): int
    {
        if ($this->picks === null) {
            return 0;
        }
        $total = 0;
        foreach ([['coaches', 'coach'], ['sponsors', 'sponsor']] as [$kind, $slot]) {
            $total += $this->catalogue()->find($kind, $this->picks[$slot])['effects'][$key] ?? 0;
        }

        return $total;
    }

    /** The buffs a Commander gives this unit on the board. @return array<string, int> */
    private function commanderBonus(string $unit): array
    {
        if ($this->picks === null) {
            return $this->pickBlock('bonus');
        }
        $commander = $this->catalogue()->find('commanders', $this->picks['commander']);
        $bonus = $commander['all'];
        if ($this->registry->unit($unit)['theme'] === $commander['id']) {
            foreach ($commander['theme'] as $key => $amount) {
                $bonus[$key] = ($bonus[$key] ?? 0) + $amount;
            }
        }
        $percent = Rules::commanderPercent($this->round);
        $bonus = array_map(fn (int $amount) => intdiv($amount * $percent, 100), $bonus);
        // the Coach and the Sponsor may give every unit something too (not scaled by the Commander's rank)
        foreach ($this->pickBlock('bonus') as $key => $amount) {
            $bonus[$key] = ($bonus[$key] ?? 0) + $amount;
        }

        return $bonus;
    }

    /** What the Coach and Sponsor's `bonus` or `enemy` block adds up to. @return array<string, int> */
    private function pickBlock(string $block): array
    {
        $total = [];
        $add = function (array $from) use (&$total) {
            foreach ($from as $key => $amount) {
                $total[$key] = ($total[$key] ?? 0) + $amount;
            }
        };
        if ($this->picks !== null) {
            foreach ([['coaches', 'coach'], ['sponsors', 'sponsor']] as [$kind, $slot]) {
                $add($this->catalogue()->find($kind, $this->picks[$slot])[$block] ?? []);
            }
        }
        foreach ($this->relics as $id) {
            $add(Relics::default()->relic($id)[$block] ?? []);
        }

        return $total;
    }

    /** How strong the board is now, as ghosts are matched on it. */
    public function power(): int
    {
        return Rules::power($this->board, fn (string $unit) => $this->registry->unit($unit)['tier']);
    }

    /** How strong the waiting opponent is, on the same count as power(): unit tiers and copies, nothing about buffs or placement. */
    public function opponentPower(): ?int
    {
        if ($this->opponent === null) {
            return null;
        }

        return Rules::power($this->opponent['units'], fn (string $unit) => $this->registry->unit($unit)['tier']);
    }

    public function rerollCost(): int
    {
        return $this->freeRerolls > 0 ? 0 : max(0, Rules::REROLL_COST - $this->effect('reroll_discount'));
    }

    public function xpCost(): int
    {
        return Rules::XP_COST;
    }

    public function unitCost(string $unit): int
    {
        $tier = $this->registry->unit($unit)['tier'];

        return $tier >= 4 ? max(1, $tier - $this->effect('tier_discount')) : $tier;
    }

    public function boardSize(): int
    {
        return $this->level + $this->effect('extra_slot');
    }

    public function wallsAllowed(): int
    {
        $base = Rules::wallsAllowed($this->round);

        return $base === 0 ? 0 : $base + $this->effect('extra_wall');
    }

    public function maxInterest(): int
    {
        return Rules::MAX_INTEREST + $this->effect('max_interest');
    }

    // --- the GameEngine contract -------------------------------------------------------------------------------

    public function awaitedSeat(): int
    {
        return self::SEAT;
    }

    public function isAnswering(): bool
    {
        return false;
    }

    public function isFinished(): bool
    {
        return $this->status !== 'shop';
    }

    /** Every round is a turn of the same player, with a clock of its own when the run is paced. */
    public function turnNumber(): int
    {
        return $this->round;
    }

    public function winnerSeat(): ?int
    {
        return $this->status === 'won' ? self::SEAT : null;
    }

    /** @return list<Event> */
    public function forceAdvance(): array
    {
        return $this->ready();
    }

    /**
     * @param  array<string, mixed>  $action
     * @return list<Event>
     */
    public function act(int $seat, array $action): array
    {
        if ($seat !== self::SEAT) {
            throw new RuleViolation('This run belongs to someone else.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('This run is over.');
        }

        return match ($action['type'] ?? null) {
            'buy' => $this->buy($this->int($action, 'slot')),
            'sell' => $this->sell($this->spot($action['from'] ?? null)),
            'move' => $this->move($this->spot($action['from'] ?? null), $this->spot($action['to'] ?? null)),
            'reroll' => $this->reroll(),
            'rehearse' => $this->testFight(),
            'buy_xp' => $this->buyXp(),
            'place_wall' => $this->placeWall($this->edge($action)),
            'remove_wall' => $this->removeWall($this->edge($action)),
            'ready' => $this->ready(),
            'relic' => $this->takeRelic($this->int($action, 'index')),
            'skip_relic' => $this->skipRelic(),
            default => throw new RuleViolation('Unknown action.'),
        };
    }

    // --- the shop ------------------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function buy(int $slot): array
    {
        $unit = $this->shop[$slot] ?? throw new RuleViolation('Nothing to buy there.');
        $tier = $this->unitCost($unit);
        if ($this->gold < $tier) {
            throw new RuleViolation("{$unit} costs {$tier} gold.");
        }
        if ($this->freeBench() === null && $this->copies($unit, 1) < 2) {
            throw new RuleViolation('The bench is full.');
        }
        $this->gold -= $tier;
        $this->shop[$slot] = null;
        $events = [new Event('buy', ['unit' => $unit, 'slot' => $slot, 'cost' => $tier, 'gold' => $this->gold])];
        $free = $this->freeBench();
        if ($free !== null) {
            $this->bench[$free] = ['unit' => $unit, 'star' => 1];
        } else {
            // a full bench only takes it because it completes three: the new copy and two held ones become one
            $this->mergeThree($unit, 1, extra: true);
            $events[] = new Event('merge', ['unit' => $unit, 'star' => 2]);
        }

        return [...$events, ...$this->mergeAll()];
    }

    /** @return list<Event> */
    private function reroll(): array
    {
        $cost = $this->rerollCost();
        if ($this->gold < $cost) {
            throw new RuleViolation("A reroll costs {$cost} gold.");
        }
        if ($this->freeRerolls > 0) {
            $this->freeRerolls--;
        }
        $this->gold -= $cost;
        $this->refreshShop();

        return [new Event('reroll', ['gold' => $this->gold, 'shop' => $this->shop])];
    }

    /** @return list<Event> */
    private function buyXp(): array
    {
        if ($this->level >= Rules::MAX_LEVEL) {
            throw new RuleViolation('Already at the top level.');
        }
        if ($this->gold < Rules::XP_COST) {
            throw new RuleViolation('Experience costs '.Rules::XP_COST.' gold.');
        }
        $this->gold -= Rules::XP_COST;

        return $this->gainXp(Rules::XP_BOUGHT);
    }

    /** @return list<Event> */
    private function gainXp(int $amount): array
    {
        $this->xp += $amount;
        $events = [];
        while ($this->level < Rules::MAX_LEVEL && $this->xp >= Rules::XP_TO_LEVEL[$this->level]) {
            $this->xp -= Rules::XP_TO_LEVEL[$this->level];
            $this->level++;
            $events[] = new Event('level', ['level' => $this->level]);
        }
        if ($this->level >= Rules::MAX_LEVEL) {
            $this->xp = 0;
        }

        return [new Event('xp', ['xp' => $this->xp, 'level' => $this->level, 'gold' => $this->gold]), ...$events];
    }

    /** Return the unsold offers to the pool and deal a fresh shop. */
    private function refreshShop(): void
    {
        foreach ($this->shop as $unit) {
            if ($unit !== null) {
                $this->pool->give($unit);
            }
        }
        $odds = Rules::SHOP_ODDS[$this->level];
        $shop = [];
        for ($i = 0; $i < Rules::SHOP_SIZE; $i++) {
            $shop[] = $this->drawUnit($odds);
        }
        $this->shop = $shop;
    }

    /** @param  list<int>  $odds percent by tier */
    private function drawUnit(array $odds): ?string
    {
        $roll = $this->roll(100);
        $tier = 1;
        foreach ($odds as $i => $chance) {
            if ($roll < $chance) {
                $tier = $i + 1;
                break;
            }
            $roll -= $chance;
        }
        // a tier that has run dry (or no unit yet) gives way to the next lower one, then to any higher one
        $order = array_merge(range($tier, 1), $tier < 5 ? range($tier + 1, 5) : []);
        foreach ($order as $t) {
            $available = $this->pool->available($t);
            if ($available === []) {
                continue;
            }
            // the Commander's own theme turns up twice as often
            $weights = [];
            foreach ($available as $unit => $copies) {
                $weights[$unit] = $copies * ($this->picks !== null && $this->registry->unit($unit)['theme'] === $this->picks['commander'] ? 2 : 1);
            }
            $pick = $this->roll(array_sum($weights));
            foreach ($weights as $unit => $copies) {
                if ($pick < $copies) {
                    $this->pool->take($unit);

                    return $unit;
                }
                $pick -= $copies;
            }
        }

        return null;
    }

    private function roll(int $max): int
    {
        return Rand::draw($this->seed, $this->draws++, $max);
    }

    // --- the board and the bench ---------------------------------------------------------------------------------

    /** @return list<Event> */
    private function sell(array $from): array
    {
        $held = $this->take($from);
        $tier = $this->registry->unit($held['unit'])['tier'];
        $this->gold += Rules::sellValue($tier, $held['star']);
        $this->pool->give($held['unit'], Rules::copies($held['star']));

        return [new Event('sell', ['unit' => $held['unit'], 'star' => $held['star'], 'gold' => $this->gold])];
    }

    /**
     * Move a unit between bench slots and board tiles; a unit already at the destination swaps places with it.
     *
     * @param  array{zone: string, ref: string|int}  $from
     * @param  array{zone: string, ref: string|int}  $to
     * @return list<Event>
     */
    private function move(array $from, array $to): array
    {
        $this->assertSpot($to);
        $mover = $this->look($from) ?? throw new RuleViolation('There is nothing there to move.');
        $other = $this->look($to);
        if ($to['zone'] === 'board' && $from['zone'] !== 'board' && $other === null && count($this->board) >= $this->boardSize()) {
            throw new RuleViolation("Your board holds {$this->boardSize()} units at level {$this->level}.");
        }
        $this->put($from, $other);
        $this->put($to, $mover);

        return [new Event('move', ['from' => $from, 'to' => $to])];
    }

    /** @param  array{zone: string, ref: string|int}  $spot */
    private function assertSpot(array $spot): void
    {
        if ($spot['zone'] === 'bench' && ! array_key_exists($spot['ref'], $this->bench)) {
            throw new RuleViolation('There is no such bench slot.');
        }
        if ($spot['zone'] === 'board' && ! $this->ownTile((string) $spot['ref'])) {
            throw new RuleViolation('Units stand on your own half of the board.');
        }
    }

    private function ownTile(string $key): bool
    {
        try {
            $hex = Hex::fromKey($key);
        } catch (\Throwable) {
            return false;
        }

        return Arena::inZone('a', $hex) && Arena::standard()->grid->contains($hex);
    }

    /** @param  array{zone: string, ref: string|int}  $spot @return ?array{unit: string, star: int} */
    private function look(array $spot): ?array
    {
        return $spot['zone'] === 'bench' ? ($this->bench[$spot['ref']] ?? null) : ($this->board[(string) $spot['ref']] ?? null);
    }

    /** @param  array{zone: string, ref: string|int}  $spot @param  ?array{unit: string, star: int}  $unit */
    private function put(array $spot, ?array $unit): void
    {
        if ($spot['zone'] === 'bench') {
            $this->bench[$spot['ref']] = $unit;

            return;
        }
        if ($unit === null) {
            unset($this->board[(string) $spot['ref']]);
        } else {
            $this->board[(string) $spot['ref']] = $unit;
        }
    }

    /** @param  array{zone: string, ref: string|int}  $spot @return array{unit: string, star: int} */
    private function take(array $spot): array
    {
        $this->assertSpot($spot);
        $held = $this->look($spot) ?? throw new RuleViolation('There is nothing there.');
        $this->put($spot, null);

        return $held;
    }

    private function freeBench(): ?int
    {
        foreach ($this->bench as $i => $slot) {
            if ($slot === null) {
                return $i;
            }
        }

        return null;
    }

    /** How many of this unit, at this many stars, the player holds on the bench and the board. */
    private function copies(string $unit, int $star): int
    {
        $n = 0;
        foreach ([...$this->bench, ...array_values($this->board)] as $held) {
            $n += $held !== null && $held['unit'] === $unit && $held['star'] === $star ? 1 : 0;
        }

        return $n;
    }

    /**
     * Three of a unit at the same stars become one with a star more, standing where the board copy did (or on the
     * bench), and that can chain.
     *
     * @return list<Event>
     */
    private function mergeAll(): array
    {
        $events = [];
        do {
            $merged = false;
            foreach ($this->registry->units() as $id => $_) {
                foreach ([1, 2] as $star) {
                    if ($this->copies($id, $star) >= 3) {
                        $this->mergeThree($id, $star);
                        $events[] = new Event('merge', ['unit' => $id, 'star' => $star + 1]);
                        $merged = true;
                    }
                }
            }
        } while ($merged);

        return $events;
    }

    /** @param  bool  $extra  the third copy is not placed anywhere yet: only two are held, and one of them becomes the merged unit */
    private function mergeThree(string $unit, int $star, bool $extra = false): void
    {
        $spots = [];
        foreach (array_keys($this->board) as $key) {
            $spots[] = ['zone' => 'board', 'ref' => $key];
        }
        foreach (array_keys($this->bench) as $i) {
            $spots[] = ['zone' => 'bench', 'ref' => $i];
        }
        $found = array_values(array_filter($spots, fn (array $s) => ($u = $this->look($s)) !== null && $u['unit'] === $unit && $u['star'] === $star));
        $found = array_slice($found, 0, $extra ? 2 : 3);
        $this->put($found[0], ['unit' => $unit, 'star' => $star + 1]);
        foreach (array_slice($found, 1) as $spot) {
            $this->put($spot, null);
        }
    }

    // --- walls ---------------------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function placeWall(string $edge): array
    {
        if (count($this->walls) >= $this->wallsAllowed()) {
            throw new RuleViolation($this->wallsAllowed() === 0 ? 'Walls come in from round 3.' : 'You already have all the walls you may.');
        }
        [$a, $b] = $this->hexes($edge);
        $own = fn (Hex $h) => Arena::inZone('a', $h) && Arena::standard()->grid->contains($h);
        if (! $own($a) || ! $own($b) || $a->distanceTo($b) !== 1) {
            throw new RuleViolation('A wall goes between two neighbouring tiles of your own half.');
        }
        $key = HexMap::edgeKey($a, $b);
        if (in_array($key, $this->walls, true)) {
            throw new RuleViolation('There is a wall there already.');
        }
        $this->walls[] = $key;

        return [new Event('wall', ['edge' => $key, 'walls' => $this->walls])];
    }

    /** @return list<Event> */
    private function removeWall(string $edge): array
    {
        [$a, $b] = $this->hexes($edge);
        $key = HexMap::edgeKey($a, $b);
        if (! in_array($key, $this->walls, true)) {
            throw new RuleViolation('There is no wall there.');
        }
        $this->walls = array_values(array_diff($this->walls, [$key]));

        return [new Event('wall', ['edge' => $key, 'walls' => $this->walls])];
    }

    /** @return array{Hex, Hex} */
    private function hexes(string $edge): array
    {
        try {
            $pair = explode('|', $edge);
            if (count($pair) !== 2) {
                throw new \InvalidArgumentException;
            }

            return [Hex::fromKey($pair[0]), Hex::fromKey($pair[1])];
        } catch (\Throwable) {
            throw new RuleViolation('A wall is two tiles joined by |.');
        }
    }

    // --- the round -----------------------------------------------------------------------------------------------

    /**
     * A test fight: the coming fight played out and shown, changing nothing but the number of tests left this round.
     *
     * @return list<Event>
     */
    private function testFight(): array
    {
        if ($this->offer !== null) {
            throw new RuleViolation('Choose your reward first.');
        }
        if ($this->effect('rehearsals') === 0) {
            throw new RuleViolation('Your Coach does not offer test fights.');
        }
        if ($this->rehearsalsLeft <= 0) {
            throw new RuleViolation('No test fights left this round.');
        }
        $this->rehearsalsLeft--;
        $result = $this->rehearse();

        return [new Event('rehearsal', [
            'round' => $this->round, 'opponent' => $this->opponent['label'], 'winner' => $result->winner, 'rehearsal' => true, 'left' => $this->rehearsalsLeft,
            'walls' => array_values(array_unique([...$this->walls, ...$this->opponent['walls']])), 'setup' => $result->setup, 'events' => $result->events,
        ])];
    }

    /** Fight this round's opponent, take or deal the damage, and start the next round (or end the run). @return list<Event> */
    private function ready(): array
    {
        $opponent = $this->opponent ?? throw new RuleViolation('No opponent is waiting.');
        if ($this->offer !== null) {
            throw new RuleViolation('Choose your reward first.');
        }
        $snapshot = new Event('snapshot', [
            'round' => $this->round, 'power' => $this->power(), 'seed' => $this->seed, 'picks' => $this->picks, 'walls' => $this->walls,
            'units' => array_map(fn (string $hex, array $u) => ['unit' => $u['unit'], 'hex' => $hex, 'star' => $u['star']], array_keys($this->board), array_values($this->board)),
        ], only: self::SERVICE);
        $result = $this->rehearse();

        $damage = 0;
        if ($result->winner === 'b') {
            $tiers = array_sum(array_map(fn (array $s) => $this->registry->unit($s['unit'])['tier'], $result->survivors));
            $left = Rules::healthAfter($this->hp, Rules::fightDamage($this->round, $tiers));
            $damage = $this->hp - $left;
            $this->hp = $left;
        }
        $this->streak = match ($result->winner) {
            'a' => max(1, $this->streak + 1),
            'b' => min(-1, $this->streak - 1),
            default => $this->streak,
        };
        $this->history[] = ['round' => $this->round, 'winner' => $result->winner, 'damage' => $damage, 'hp' => $this->hp, 'opponent' => $opponent['label'], 'units' => array_values(array_unique(array_column($this->board, 'unit'))),
            'power' => $this->power(), 'starred' => count(array_filter($this->board, fn (array $u) => $u['star'] >= 2)), 'enemy_power' => Rules::power($opponent['units'], fn (string $unit) => $this->registry->unit($unit)['tier'])];
        $events = [$snapshot, new Event('fight', [
            'round' => $this->round, 'opponent' => $opponent['label'], 'ghost' => $opponent['ghost'] ?? null, 'winner' => $result->winner, 'damage' => $damage, 'hp' => $this->hp,
            'walls' => array_values(array_unique([...$this->walls, ...$opponent['walls']])), 'setup' => $result->setup, 'events' => $result->events,
        ])];

        $this->returnOpponent();
        if ($this->hp <= 0) {
            $this->status = 'lost';

            return [...$events, new Event('run_end', ['status' => 'lost', 'round' => $this->round, 'hp' => $this->hp])];
        }
        if ($this->round >= Rules::MAX_ROUNDS) {
            $this->status = 'won';

            return [...$events, new Event('run_end', ['status' => 'won', 'round' => $this->round, 'hp' => $this->hp])];
        }

        $streak = Rules::streakBonus($this->streak) + (abs($this->streak) >= 2 ? $this->effect('streak_bonus') : 0);
        $income = Rules::BASE_INCOME + $this->effect('income') + Rules::interest($this->gold, $this->maxInterest()) + $streak + ($result->winner === 'a' ? 1 + $this->effect('win_bonus') : 0);
        $this->gold += $income;
        $beatBoss = $result->winner === 'a' && isset($opponent['boss']);
        $this->round++;
        $events[] = new Event('round', ['round' => $this->round, 'income' => $income, 'gold' => $this->gold]);
        if ($beatBoss && ($offer = Relics::default()->offer($this->seed, $this->round - 1, $this->relics)) !== []) {
            $this->offer = $offer;
            $events[] = new Event('reward', ['boss' => $opponent['boss']['name'], 'offer' => $offer]);
        }
        if ($this->picks !== null && Rules::commanderRank($this->round) > Rules::commanderRank($this->round - 1)) {
            $events[] = new Event('commander_rank', ['rank' => Rules::commanderRank($this->round), 'percent' => Rules::commanderPercent($this->round)]);
        }
        array_push($events, ...$this->gainXp(Rules::XP_PER_ROUND + $this->effect('xp_round')));
        $this->beginRound();

        return $events;
    }

    /**
     * The fight against this round's opponent, played out for a board and walls (the ones held now unless others are
     * given) without changing anything. It is the very fight `ready` has, so it says what would happen.
     *
     * @param  ?array<string, array{unit: string, star: int}>  $board  tile => unit
     * @param  ?list<string>  $walls
     */
    public function rehearse(?array $board = null, ?array $walls = null, ?array $against = null): BattleResult
    {
        $opponent = $against ?? $this->opponent ?? throw new RuleViolation('No opponent is waiting.');
        $map = Arena::standard();
        foreach ([...($walls ?? $this->walls), ...$opponent['walls']] as $edge) {
            [$a, $b] = $this->hexes($edge);
            $map->addWall($a, $b);
        }
        $mine = array_map(fn (string $hex, array $u) => ['unit' => $u['unit'], 'hex' => $hex, 'star' => $u['star'], 'bonus' => $this->commanderBonus($u['unit'])], array_keys($board ?? $this->board), array_values($board ?? $this->board));

        // a Coach that weakens the enemy takes that much health and attack off every unit it fights
        $weaken = $this->effect('enemy_weaken');
        $debuff = $this->pickBlock('enemy');
        if ($weaken > 0) {
            $debuff['hp_pct'] = ($debuff['hp_pct'] ?? 0) - $weaken;
            $debuff['attack_pct'] = ($debuff['attack_pct'] ?? 0) - $weaken;
        }
        $enemy = array_map(function (array $u) use ($debuff) {
            $bonus = $u['bonus'] ?? [];
            foreach ($debuff as $key => $amount) {
                $bonus[$key] = ($bonus[$key] ?? 0) + $amount;
            }

            return $bonus === [] ? $u : [...$u, 'bonus' => $bonus];
        }, $opponent['units']);

        // crits are rolled from the seed: the same one for a rehearsal as for the fight it rehearses
        return Battle::run($map, $mine, $enemy, $this->registry, ($this->seed & 0x7FFFFFFF) + $this->round * 7919);
    }

    /** A fresh shop and the round's opponent, whose units come out of the pool while it faces you. */
    private function beginRound(): void
    {
        $this->freeRerolls = $this->effect('free_reroll');
        $this->rehearsalsLeft = $this->effect('rehearsals');
        $this->refreshShop();
        if (Rules::isBoss($this->round)) {
            // a boss is the round's made-up board with the boss's own strengths on every unit; a ghost never stands in for one
            $boss = Relics::default()->bossFor($this->seed, $this->round);
            $board = BotBoard::build($this->seed, $this->round, $this->registry);
            $opponent = [...$board, 'label' => 'Boss: '.$boss['name'], 'boss' => ['id' => $boss['id'], 'name' => $boss['name'], 'text' => $boss['text']],
                'units' => array_map(fn (array $u) => [...$u, 'bonus' => Rules::bossBonus($boss['bonus'], $this->round)], $board['units'])];
        } else {
            $opponent = $this->source?->ghost($this->round, $this->power(), $this->seed) ?? BotBoard::build($this->seed, $this->round, $this->registry);
        }
        $taken = [];
        foreach ($opponent['units'] as $u) {
            $taken[$u['unit']] = ($taken[$u['unit']] ?? 0) + $this->pool->take($u['unit'], Rules::copies($u['star']));
        }
        $this->opponent = [...$opponent, 'taken' => $taken];
    }

    /** @return list<Event> */
    private function takeRelic(int $index): array
    {
        $id = ($this->offer ?? throw new RuleViolation('There is no reward to take.'))[$index] ?? throw new RuleViolation('Pick one of the relics on offer.');
        $this->relics[] = $id;
        $this->offer = null;

        return [new Event('relic', ['relic' => $id])];
    }

    /** @return list<Event> */
    private function skipRelic(): array
    {
        if ($this->offer === null) {
            throw new RuleViolation('There is no reward to take.');
        }
        $this->offer = null;
        $this->gold += Rules::RELIC_SKIP_GOLD;

        return [new Event('relic', ['relic' => null, 'gold' => Rules::RELIC_SKIP_GOLD])];
    }

    private function returnOpponent(): void
    {
        foreach ($this->opponent['taken'] ?? [] as $unit => $copies) {
            $this->pool->give($unit, $copies);
        }
    }

    // --- reading actions -----------------------------------------------------------------------------------------

    /** @param  array<string, mixed>  $action */
    private function int(array $action, string $key): int
    {
        return is_int($action[$key] ?? null) ? $action[$key] : throw new RuleViolation("The action needs a whole number called {$key}.");
    }

    /** @param  array<string, mixed>  $action */
    private function edge(array $action): string
    {
        return is_string($action['edge'] ?? null) ? $action['edge'] : throw new RuleViolation('The action needs an edge.');
    }

    /** @return array{zone: string, ref: string|int} */
    private function spot(mixed $raw): array
    {
        if (! is_array($raw) || ! in_array($raw['zone'] ?? null, ['bench', 'board'], true)) {
            throw new RuleViolation('A place is on the bench or the board.');
        }
        $ref = $raw['ref'] ?? null;
        if ($raw['zone'] === 'bench' ? ! is_int($ref) : ! is_string($ref)) {
            throw new RuleViolation('A place needs a bench slot number or a tile.');
        }

        return ['zone' => $raw['zone'], 'ref' => $ref];
    }

    // --- saving --------------------------------------------------------------------------------------------------

    public function toArray(): array
    {
        return [
            'seed' => $this->seed, 'draws' => $this->draws, 'round' => $this->round, 'hp' => $this->hp, 'gold' => $this->gold, 'level' => $this->level,
            'xp' => $this->xp, 'streak' => $this->streak, 'shop' => $this->shop, 'bench' => $this->bench, 'board' => $this->board, 'walls' => $this->walls,
            'pool' => $this->pool->toArray(), 'opponent' => $this->opponent, 'status' => $this->status, 'history' => $this->history,
            'picks' => $this->picks, 'free_rerolls' => $this->freeRerolls, 'rehearsals_left' => $this->rehearsalsLeft,
            'relics' => $this->relics, 'offer' => $this->offer,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, ?UnitRegistry $registry = null, ?OpponentSource $source = null): self
    {
        $registry ??= UnitRegistry::default();
        $run = new self($d['seed'], Pool::fromArray($d['pool'], $registry), $registry);
        $run->source = $source;
        foreach (['draws', 'round', 'hp', 'gold', 'level', 'xp', 'streak', 'shop', 'bench', 'board', 'walls', 'opponent', 'status', 'history'] as $field) {
            $run->{$field} = $d[$field];
        }
        $run->picks = $d['picks'] ?? null;
        $run->freeRerolls = $d['free_rerolls'] ?? 0;
        $run->rehearsalsLeft = $d['rehearsals_left'] ?? 0;
        $run->relics = $d['relics'] ?? [];
        $run->offer = $d['offer'] ?? null;

        return $run;
    }
}
