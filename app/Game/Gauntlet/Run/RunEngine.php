<?php

namespace App\Game\Gauntlet\Run;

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

    /** The run modifier's id: a rule for the whole table all run (null in a run saved before they existed). */
    public ?string $modifier = null;

    /** Keep this shop for the next round instead of dealing a new one. */
    public bool $shopLocked = false;

    /** @var list<string> items won (boss drops and knockouts) or taken off units that no unit wears yet */
    public array $stash = [];

    /** How many items have dropped for this run this round (so two drops in one round differ). */
    public int $itemDraws = 0;

    /** @var list<array{from: string, items: list<string>, sold: list<string>}> what dropped when the last fight was collected */
    public array $loot = [];

    /** @var array<string, int> copies of each unit that fallen rivals gave back to the pool, which a Scavenger buys for less */
    public array $salvage = [];

    /** @var list<?string> unit ids on offer, null where one was bought */
    public array $shop = [];

    /** @var list<?array{unit: string, star: int, items?: array<string, string>}> */
    public array $bench;

    /** @var array<string, array{unit: string, star: int, items?: array<string, string>}> tile key => unit, on the player's half */
    public array $board = [];

    /** @var list<string> edge keys of the walls the player has put up */
    public array $walls = [];

    /** @var ?array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>, taken: array<string, int>, boss?: array{id: string, name: string, text: string, beast?: string}, rival?: ?int, ghost?: mixed} */
    public ?array $opponent = null;

    /** @var 'shop'|'won'|'lost'|'out' (a rival that fell) */
    public string $status = 'shop';

    /** The Commander, Coach and Sponsor this run chose, or null for a plain run. @var ?array{commander: string, coach: string, sponsor: string} */
    public ?array $picks = null;

    /** The seven other players, kept for the whole run (empty for a run saved before lobbies, which fights one opponent at a time as it always did). @var list<array<string, mixed>> */
    public array $rivals = [];

    /** Who fights whom this round: pairs of rival ids, 0 being the player; the one with no partner is null. @var list<array{0: int, 1: ?int}> */
    public array $pairs = [];

    /** A fight that has been played but not yet paid out: nothing in it has touched health, gold or the table until `collect`. @var ?array<string, mixed> */
    public ?array $pending = null;

    /** What each kind of unit has done this run, and in the last fight (see UnitLedger). @var array<string, array<string, int>> */
    public array $stats = [];

    /** @var array<string, array<string, int>> */
    public array $lastStats = [];

    /** What the last collected round did to the table. @var list<array<string, mixed>> */
    public array $recent = [];

    public int $wins = 0;

    public int $losses = 0;

    /** The round the player went out in, and where they finished, once the run is over. */
    public ?int $placement = null;

    /** A rival's own run: it shops, levels and fields a board like a player but fights only at the table, never an opponent of its own. */
    public bool $headless = false;

    /**
     * A human's run at a multiplayer table (`Table\TableEngine`): it has no opponent of its own and no rivals inside it; the
     * table deals the opponent and hands over the fight to be watched (`holdFight`), and `collect` pays it out as it does a solo run.
     */
    public bool $seated = false;

    /** Set by the table just before the last `collect`: the table is over, so the run ends there whatever its health. */
    public bool $closing = false;

    /** @var array<int, self> the rivals' runs built from their saved state, by rival id (runtime only: the state lives in the rival) */
    private array $engines = [];

    /** @var array<int, ?array<string, mixed>> the boards of this round, by rival id (made up again when asked, so never saved) */
    private array $boards = [];

    /** @var list<string> relic ids the run holds */
    public array $relics = [];

    /** @var ?list<string> relics on offer after a boss, until one is taken (or the gold instead) */
    public ?array $offer = null;

    /** How well this player has been doing (see GauntletResult::rating): ghosts and rivals are matched to it. Null for a player with no finished run. */
    public ?int $rating = null;

    /** The shop event waiting for an answer (its id), until a choice is made: no fight before that. */
    public ?string $event = null;

    /** Rerolls the Coach still gives this round. */
    public int $freeRerolls = 0;

    /** How strong the table is (`Rules::DIFFICULTIES`), or null for a run saved before there was a choice. */
    public ?string $difficulty = null;

    /** The day (`Y-m-d`, UTC) of the daily run this is, or null for an ordinary run (`Daily`). */
    public ?string $daily = null;

    /** For a rival's own run: the gold it earns less each round than a player would. */
    private int $incomePenalty = Rules::RIVAL_INCOME_PENALTY;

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

    /**
     * @param  ?array{commander: string, coach: string, sponsor: string}  $picks
     * @param  string|array{income_penalty: int, stars_pct: int}|null  $difficulty  a level of `Rules::DIFFICULTIES`, or a table of
     *                                                                              its own (the simulator's, for tuning)
     */
    public static function start(int $seed, ?UnitRegistry $registry = null, ?array $picks = null, ?OpponentSource $source = null, bool $lobby = false, ?int $rating = null, string|array|null $difficulty = null): self
    {
        $registry ??= UnitRegistry::default();
        $run = new self($seed, Pool::full($registry), $registry);
        $run->source = $source;
        $run->rating = $rating;
        $run->modifier = Modifiers::default()->idFor($seed);
        if ($picks !== null) {
            $run->choose($picks);
        }
        if ($lobby) {
            $commanders = array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name']], $run->catalogue()->all('commanders'));
            // the table is seven made-up players shopping from the run's own pool; saved runs no longer take seats (they
            // did not share the pool, and a player's own old runs came back at them). Lobby still plays a run saved with them.
            $run->rivals = Lobby::create($seed, null, $commanders, $rating);
            $difficulty ??= Rules::DEFAULT_DIFFICULTY;
            $run->difficulty = is_array($difficulty) ? 'custom' : $difficulty;
            $table = is_array($difficulty) ? $difficulty : Rules::DIFFICULTIES[$difficulty] ?? throw new \InvalidArgumentException("Unknown difficulty {$difficulty}.");
            // every made-up rival plays a run of its own, from the same pool of copies as the player; the strongest of them
            // (by scale) are the ones that play for merges
            $byScale = array_column($run->rivals, 'scale', 'id');
            arsort($byScale);
            $merging = array_slice(array_keys($byScale), 0, (int) round(count($byScale) * $table['stars_pct'] / 100));
            foreach ($run->rivals as $i => $r) {
                if ($r['kind'] === 'bot') {
                    $run->engines[$r['id']] = self::rival($r['seed'], $registry, $run->pool, self::picksFor($r, $run->catalogue()), $run->modifier);
                    $run->engines[$r['id']]->incomePenalty = $table['income_penalty'];
                    $run->rivals[$i]['skill'] = in_array($r['id'], $merging, true) ? 'stars' : 'basic';
                    $run->saveEngine($r['id']);
                }
            }
        }
        $run->beginRound();

        return $run;
    }

    /** Most actions a rival may take shopping in a round. */
    private const RIVAL_ACTIONS = 60;

    /** A made-up player's run: no Commander, no opponent of its own, dealt from the given (shared) pool. */
    public static function rival(int $seed, UnitRegistry $registry, Pool $pool, ?array $picks = null, ?string $modifier = null): self
    {
        $run = new self($seed, $pool, $registry);
        $run->headless = true;
        $run->modifier = $modifier;
        if ($picks !== null) {
            $run->choose($picks);
        }
        $run->beginRound();

        return $run;
    }

    /**
     * A human's run at a table: the Commander, Coach and Sponsor they chose, a shop dealt from the table's shared pool, and no opponent
     * (the table sets one each round).
     *
     * @param  array{commander: string, coach: string, sponsor: string}  $picks
     */
    public static function seated(int $seed, UnitRegistry $registry, Pool $pool, array $picks, ?string $modifier): self
    {
        $run = new self($seed, $pool, $registry);
        $run->seated = true;
        $run->modifier = $modifier;
        $run->choose($picks);
        $run->beginRound();

        return $run;
    }

    /**
     * The Commander a made-up rival is shown with, and a Coach and Sponsor drawn from its seed: it plays with their buffs as a player does.
     *
     * @param  array<string, mixed>  $rival
     * @return array{commander: string, coach: string, sponsor: string}
     */
    public static function picksFor(array $rival, Picks $catalogue): array
    {
        $commanders = $catalogue->all('commanders');
        $named = array_values(array_filter($commanders, fn (array $c) => $c['name'] === $rival['commander']));
        $coaches = $catalogue->all('coaches');
        $sponsors = $catalogue->all('sponsors');

        return [
            'commander' => ($named[0] ?? $commanders[Rand::draw($rival['seed'], 1, count($commanders))])['id'],
            'coach' => $coaches[Rand::draw($rival['seed'], 2, count($coaches))]['id'],
            'sponsor' => $sponsors[Rand::draw($rival['seed'], 3, count($sponsors))]['id'],
        ];
    }

    /** The run of a made-up rival, built from what is saved in the rival, or null for a rival that has none (a run saved before they had). */
    private function engineOf(int $id): ?self
    {
        if (isset($this->engines[$id])) {
            return $this->engines[$id];
        }
        $state = $this->rivals[$id - 1]['engine'] ?? null;

        return $state === null ? null : $this->engines[$id] = self::fromArray($state, $this->registry, null, $this->pool);
    }

    /** Keep a rival's run in the rival, so it is saved with this one. */
    private function saveEngine(int $id): void
    {
        $this->rivals[$id - 1]['engine'] = $this->engines[$id]->toArray(withPool: false);
    }

    /**
     * Before the rivals shop again, keep the board each of them fought with in the round just over: the player may scout
     * it. Only last round's: the board a rival fields this round stays the Coach who scouts' secret. A rival that is out
     * keeps the last board it had.
     */
    private function noteRivalBoards(): void
    {
        foreach ($this->rivals as $i => $r) {
            $e = $r['out'] === null ? $this->engineOf($r['id']) : null;
            if ($e === null || $e->board === []) {
                continue;
            }
            $this->rivals[$i]['seen'] = [
                'round' => $this->round - 1,
                'units' => array_map(fn (string $hex, array $u) => ['unit' => $u['unit'], 'star' => $u['star'], 'hex' => $hex, 'items' => $u['items'] ?? []], array_keys($e->board), array_values($e->board)),
                'walls' => $e->walls,
            ];
        }
    }

    /** Every rival still in shops for the round (it has the gold and shop its own run has dealt it). */
    private function shopRivals(): void
    {
        foreach ($this->rivals as $r) {
            $e = $r['out'] === null ? $this->engineOf($r['id']) : null;
            if ($e === null) {
                continue;
            }
            $bot = new RunBot($this->registry, skill: $r['skill'] ?? 'basic');
            for ($i = 0; $i < self::RIVAL_ACTIONS; $i++) {
                try {
                    $action = $bot->nextAction($e);
                    if ($action['type'] === 'ready') {
                        break;
                    }
                    $e->act(self::SEAT, $action);
                } catch (RuleViolation) {
                    break;
                }
            }
            $this->saveEngine($r['id']);
        }
    }

    /**
     * The round is over for a rival: it was paid like a player is (nothing for a draw or a bye), and a rival that is out puts everything it held back in the pool.
     *
     * @param  array<int, ?bool>  $won  who won, by rival id
     */
    private function closeRivalRounds(array $won): void
    {
        foreach ($this->rivals as $r) {
            $e = $this->engineOf($r['id']);
            if ($e === null || $e->status === 'out') {
                continue;
            }
            if ($r['out'] !== null) {
                foreach ([...$e->bench, ...array_values($e->board)] as $held) {
                    if ($held !== null) {
                        $this->salvage[$held['unit']] = ($this->salvage[$held['unit']] ?? 0) + Rules::copies($held['star']);
                    }
                }
                $e->release();
            } else {
                $e->payRound($won[$r['id']] ?? null);
            }
            $this->saveEngine($r['id']);
        }
    }

    /** A rival's run moves to the next round: income, experience and a new shop. */
    public function payRound(?bool $won): void
    {
        $this->streak = match ($won) {
            true => max(1, $this->streak + 1),
            false => min(-1, $this->streak - 1),
            default => $this->streak,
        };
        $this->gold += max(0, Rules::BASE_INCOME + Rules::interest($this->gold, $this->maxInterest()) + Rules::streakBonus($this->streak) + ($won === true ? 1 : 0) - $this->incomePenalty);
        $this->round++;
        $this->gainXp(Rules::XP_PER_ROUND);
        $this->beginRound();
    }

    /** A rival that is out: everything it held goes back in the pool. */
    public function release(): void
    {
        foreach ($this->shop as $unit) {
            if ($unit !== null) {
                $this->pool->give($unit);
            }
        }
        foreach ([...$this->bench, ...array_values($this->board)] as $held) {
            if ($held !== null) {
                $this->pool->give($held['unit'], Rules::copies($held['star']));
            }
        }
        $this->shop = array_fill(0, Rules::SHOP_SIZE, null);
        $this->bench = array_fill(0, count($this->bench), null);
        $this->board = [];
        $this->status = 'out';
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
        // a Coach that asks for a bigger board may take places off the bench
        $this->bench = array_fill(0, Rules::BENCH_SIZE - $this->effect('bench_cut'), null);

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
        // the run's modifier and any augments held count too, with or without picks
        $total = ($this->modifier === null ? 0 : Modifiers::default()->find($this->modifier)['effects'][$key] ?? 0);
        foreach ($this->relics as $id) {
            $total += Relics::default()->relic($id)['effects'][$key] ?? 0;
        }
        if ($this->picks === null) {
            return $total;
        }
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
        // an Underdog Fund makes every loss in a row worth more health (up to three)
        if ($this->streak < 0 && $this->effect('underdog_hp') > 0) {
            $bonus['hp_pct'] = ($bonus['hp_pct'] ?? 0) + $this->effect('underdog_hp') * min(3, -$this->streak);
        }

        return $bonus;
    }

    /** What the Coach, Sponsor and relics give every unit (trait "counts as" included). @return array<string, int> */
    public function bonusFor(): array
    {
        return $this->pickBlock('bonus');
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
        if ($block === 'bonus' && $this->modifier !== null) {
            $add(Modifiers::default()->find($this->modifier)['bonus'] ?? []);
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

        // the units a Sponsor discounts are the ones from tier 4, or from the tier its `discount_from` names
        $cost = $tier >= ($this->effect('discount_from') ?: 4) ? max(1, $tier - $this->effect('tier_discount')) : $tier;

        // a Scavenger buys what fallen rivals gave back to the pool for less
        return ($this->salvage[$unit] ?? 0) > 0 ? max(1, $cost - $this->effect('salvage')) : $cost;
    }

    public function boardSize(): int
    {
        return $this->level + $this->effect('extra_slot');
    }

    /** How many units may stand on the board while you shop: the limit, and a few over it. */
    public function boardRoom(): int
    {
        return $this->boardSize() + Rules::BOARD_OVERFLOW;
    }

    /** What stands between this run and a fight: a reward or the camp's visitor unanswered, or a board over its limit. */
    public function assertReady(): void
    {
        $this->assertAnswered();
        $this->assertFightable();
    }

    /** Gold a made-up player earns less each round than a person (the table's difficulty). */
    public function setIncomePenalty(int $penalty): void
    {
        $this->incomePenalty = $penalty;
    }

    /** A fight (a test one too) needs the board at its limit or under it. */
    private function assertFightable(): void
    {
        $over = count($this->board) - $this->boardSize();
        if ($over > 0) {
            throw new RuleViolation("Your board holds {$this->boardSize()} units at level {$this->level}: bench {$over} first.");
        }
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

    /**
     * The run is given up: it ends as a loss where it stands (a fight that was waiting to be watched is dropped).
     *
     * @return list<Event>
     */
    public function quit(int $seat): array
    {
        if ($seat !== self::SEAT) {
            throw new RuleViolation('This run belongs to someone else.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('This run is over.');
        }
        if ($this->pending !== null) {
            $this->returnOpponent();
            $this->opponent = [...($this->opponent ?? []), 'taken' => []];
            $this->pending = null;
        }
        $this->hp = 0;
        $this->status = 'lost';
        $this->placement = $this->rivals === [] ? null : $this->placeOf($this->round);

        return [new Event('run_end', ['status' => 'lost', 'round' => $this->round, 'hp' => 0, 'placement' => $this->placement, 'quit' => true])];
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
        if ($this->pending !== null && ! in_array($action['type'] ?? null, ['collect', 'ready'], true)) {
            throw new RuleViolation('Watch the fight first.');
        }

        return match ($action['type'] ?? null) {
            'buy' => $this->buy($this->int($action, 'slot')),
            'sell' => $this->sell($this->spot($action['from'] ?? null)),
            'move' => $this->move($this->spot($action['from'] ?? null), $this->spot($action['to'] ?? null)),
            'reroll' => $this->reroll(),
            'buy_xp' => $this->buyXp(),
            'lock_shop' => $this->lockShop(),
            'equip' => $this->equip($this->int($action, 'item'), $this->spot($action['to'] ?? null)),
            'unequip' => $this->unequip($this->spot($action['from'] ?? null), (string) ($action['itemSlot'] ?? '')),
            'sell_item' => $this->sellItem($this->int($action, 'item')),
            'ready' => $this->ready(),
            'fight' => $this->fight(),
            'collect' => $this->collect(),
            'relic' => $this->takeRelic($this->int($action, 'index')),
            'skip_relic' => $this->skipRelic(),
            'event' => $this->chooseEvent($this->int($action, 'index')),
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
        if (($this->salvage[$unit] ?? 0) > 0) {
            $this->salvage[$unit]--;
        }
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

    /**
     * Items are not sold: they drop. A boss beaten drops Rules::BOSS_DROPS, a rival knocked out Rules::KNOCKOUT_DROPS, into the
     * stash; one that finds the stash full is sold on the spot.
     *
     * @return list<Event>
     */
    public function dropItems(int $count, string $from): array
    {
        $got = [];
        $sold = [];
        if ($count === 0) {
            return [];
        }
        for ($i = 0; $i < $count; $i++) {
            $id = Items::default()->draw($this->seed, $this->round, $this->itemDraws++);
            if (count($this->stash) < Rules::STASH_SIZE) {
                $this->stash[] = $id;
                $got[] = $id;
            } else {
                $this->gold += Rules::ITEM_SELL;
                $sold[] = $id;
            }
        }

        $this->loot[] = ['from' => $from, 'items' => $got, 'sold' => $sold];

        return [new Event('loot', ['from' => $from, 'items' => $got, 'sold' => $sold, 'gold' => $this->gold])];
    }

    /** Put a stashed item on a unit (one of each slot; what it wore there goes back to the stash). @param  array{zone: string, ref: string|int}  $to @return list<Event> */
    private function equip(int $index, array $to): array
    {
        $id = $this->stash[$index] ?? throw new RuleViolation('There is no such item.');
        $this->assertSpot($to);
        $unit = $this->look($to) ?? throw new RuleViolation('There is no unit there.');
        $slot = Items::default()->find($id)['slot'];
        $old = $unit['items'][$slot] ?? null;
        array_splice($this->stash, $index, 1);
        if ($old !== null) {
            $this->stash[] = $old;
        }
        $unit['items'][$slot] = $id;
        $this->put($to, $unit);

        return [new Event('equip', ['item' => $id, 'unit' => $unit['unit']])];
    }

    /** @param  array{zone: string, ref: string|int}  $from @return list<Event> */
    private function unequip(array $from, string $slot): array
    {
        $this->assertSpot($from);
        $unit = $this->look($from) ?? throw new RuleViolation('There is no unit there.');
        $id = $unit['items'][$slot] ?? throw new RuleViolation('There is nothing on that slot.');
        if (count($this->stash) >= Rules::STASH_SIZE) {
            throw new RuleViolation('Your item stash is full.');
        }
        unset($unit['items'][$slot]);
        $this->put($from, $unit);
        $this->stash[] = $id;

        return [new Event('unequip', ['item' => $id, 'unit' => $unit['unit']])];
    }

    /** @return list<Event> */
    private function sellItem(int $index): array
    {
        $id = $this->stash[$index] ?? throw new RuleViolation('There is no such item.');
        array_splice($this->stash, $index, 1);
        $this->gold += Rules::ITEM_SELL;

        return [new Event('sell_item', ['item' => $id, 'gold' => $this->gold])];
    }

    /** Keep this shop for the next round (press again to take it back). @return list<Event> */
    private function lockShop(): array
    {
        $this->shopLocked = ! $this->shopLocked;

        return [new Event('lock', ['locked' => $this->shopLocked])];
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
        array_push($this->stash, ...array_values(array_filter($held['items'] ?? [])));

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
        if ($to['zone'] === 'board' && $from['zone'] !== 'board' && $other === null && count($this->board) >= $this->boardRoom()) {
            throw new RuleViolation("Your board has room for {$this->boardRoom()} units at level {$this->level} (only {$this->boardSize()} fight).");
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

    /** @param  array{zone: string, ref: string|int}  $spot @return ?array{unit: string, star: int, items?: array<string, string>} */
    private function look(array $spot): ?array
    {
        return $spot['zone'] === 'bench' ? ($this->bench[$spot['ref']] ?? null) : ($this->board[(string) $spot['ref']] ?? null);
    }

    /** @param  array{zone: string, ref: string|int}  $spot @param  ?array{unit: string, star: int, items?: array<string, string>}  $unit */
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

    /** @param  array{zone: string, ref: string|int}  $spot @return array{unit: string, star: int, items?: array<string, string>} */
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
                    // Fusion: two copies of a one-star unit up to the tier it names will do, if the pool has the third to spare
                    if ($star === 1 && $this->registry->unit($id)['tier'] <= $this->effect('fusion') && $this->copies($id, 1) === 2 && $this->pool->take($id, 1) === 1) {
                        $this->mergeThree($id, 1, extra: true);
                        $events[] = new Event('merge', ['unit' => $id, 'star' => 2]);
                        $merged = true;
                    } elseif ($this->copies($id, $star) >= 3) {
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
        // the merged unit keeps the items of the copies it came from, one of each slot; the rest go to the stash
        $worn = [];
        foreach ($found as $spot) {
            foreach ($this->look($spot)['items'] ?? [] as $slot => $id) {
                if (isset($worn[$slot])) {
                    $this->stash[] = $id;
                } else {
                    $worn[$slot] = $id;
                }
            }
        }
        $this->put($found[0], ['unit' => $unit, 'star' => $star + 1] + ($worn === [] ? [] : ['items' => $worn]));
        foreach (array_slice($found, 1) as $spot) {
            $this->put($spot, null);
        }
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

    /** Fight this round's opponent, take or deal the damage, and start the next round (or end the run): `fight` and `collect` in one go. @return list<Event> */
    private function ready(): array
    {
        $events = $this->pending === null ? $this->fight() : [];

        return [...$events, ...$this->collect()];
    }

    /**
     * Play this round's fight and keep what it came to, without touching health, gold, streak or the table: that is `collect`'s,
     * so a screen can play the fight back before anything it decided shows.
     *
     * @return list<Event>
     */
    private function fight(): array
    {
        $opponent = $this->opponent ?? throw new RuleViolation('No opponent is waiting.');
        $this->assertAnswered();
        if ($this->pending !== null) {
            throw new RuleViolation('The fight is already played: collect it.');
        }
        $this->assertFightable();
        $result = $this->rehearse();

        return $this->pendFight($opponent, $result, $this->fightOthers());
    }

    /**
     * A table's fight for this run: the opponent it was dealt and how it went (from this run's side, `a`), held for the screen to play back
     * exactly as a solo fight is. Nothing here touches health, gold or the table until `collect`.
     *
     * @param  array<string, mixed>  $opponent
     * @param  list<string>  $knockouts  the players this fight put out (each drops items for the winner)
     * @return list<Event>
     */
    public function holdFight(array $opponent, BattleResult $result, array $knockouts = []): array
    {
        if ($this->pending !== null) {
            throw new RuleViolation('The fight is already played: collect it.');
        }
        $this->opponent = [...$opponent, 'taken' => []];
        $events = $this->pendFight($this->opponent, $result, []);
        $this->pending['knockouts'] = $knockouts;

        return $events;
    }

    /**
     * Keep a played fight as `pending` and say what happened: the snapshot the ghosts are taken from, and the fight to be replayed.
     *
     * @param  array<string, mixed>  $opponent
     * @param  list<array{a: int, b: int, winner: string, damage: int}>  $others
     * @return list<Event>
     */
    private function pendFight(array $opponent, BattleResult $result, array $others): array
    {
        $snapshot = new Event('snapshot', [
            'round' => $this->round, 'power' => $this->power(), 'seed' => $this->seed, 'picks' => $this->picks, 'walls' => $this->walls,
            'units' => array_map(fn (string $hex, array $u) => ['unit' => $u['unit'], 'hex' => $hex, 'star' => $u['star']] + (($u['items'] ?? []) === [] ? [] : ['items' => $u['items']]), array_keys($this->board), array_values($this->board)),
        ], only: self::SERVICE);
        $tiers = array_sum(array_map(fn (array $s) => $this->registry->unit($s['unit'])['tier'], $result->survivors));
        $hit = Rules::fightDamage($this->round, $tiers);
        $damage = $result->winner === 'b' ? $this->hp - Rules::healthAfter($this->hp, $hit) : 0;
        $hpAfter = $this->hp - $damage;
        $this->pending = [
            'winner' => $result->winner, 'damage' => $damage, 'rival_damage' => $result->winner === 'a' && ($opponent['rival'] ?? null) !== null ? $hit : 0,
            'others' => $others, 'stats' => UnitLedger::fromFight($result->setup, $result->events),
            'history' => ['round' => $this->round, 'winner' => $result->winner, 'damage' => $damage, 'hp' => $hpAfter, 'opponent' => $opponent['label'], 'units' => array_values(array_unique(array_column($this->board, 'unit'))),
                'power' => $this->power(), 'starred' => count(array_filter($this->board, fn (array $u) => $u['star'] >= 2)), 'enemy_power' => Rules::power($opponent['units'], fn (string $unit) => $this->registry->unit($unit)['tier'])],
        ];

        return [$snapshot, new Event('fight', [
            'round' => $this->round, 'opponent' => $opponent['label'], 'ghost' => $opponent['ghost'] ?? null, 'winner' => $result->winner, 'damage' => $damage, 'hp' => $hpAfter,
            'walls' => array_values(array_unique([...$this->walls, ...$opponent['walls']])), 'setup' => $result->setup, 'events' => $result->events,
        ])];
    }

    /** Pay out a fight that was played: health, streak, the table, gold, then the next round (or the end of the run). @return list<Event> */
    private function collect(): array
    {
        $p = $this->pending ?? throw new RuleViolation('There is no fight to collect.');
        $this->pending = null;
        $this->loot = [];
        $opponent = $this->opponent ?? throw new RuleViolation('No opponent is waiting.');
        $winner = $p['winner'];
        $this->hp -= $p['damage'];
        $this->streak = match ($winner) {
            'a' => max(1, $this->streak + 1),
            'b' => min(-1, $this->streak - 1),
            default => $this->streak,
        };
        $this->history[] = $p['history'];
        $this->lastStats = $p['stats'] ?? [];
        $this->stats = UnitLedger::add($this->stats, $this->lastStats);
        $events = $this->settleTable($p, $opponent);
        // a table's fight that put someone out drops items for the winner
        foreach ($p['knockouts'] ?? [] as $who) {
            array_push($events, ...$this->dropItems(Rules::KNOCKOUT_DROPS, $who));
        }

        $this->returnOpponent();
        if ($this->hp <= 0 || $this->round >= Rules::MAX_ROUNDS || $this->closing || ($this->rivals !== [] && $this->standing() === [])) {
            // the units it fought are back in the pool, so its opponent no longer holds them
            $this->opponent = [...$this->opponent, 'taken' => []];
            $lost = $this->hp <= 0;
            $this->status = $lost ? 'lost' : 'won';
            $this->placement = $this->rivals === [] ? null : $this->placeOf($lost ? $this->round : null);

            return [...$events, new Event('run_end', ['status' => $this->status, 'round' => $this->round, 'hp' => $this->hp, 'placement' => $this->placement])];
        }

        $streak = Rules::streakBonus($this->streak) + (abs($this->streak) >= 2 ? $this->effect('streak_bonus') : 0);
        $income = Rules::BASE_INCOME + $this->effect('income') + Rules::interest($this->gold, $this->maxInterest()) + $streak + ($winner === 'a' ? 1 + $this->effect('win_bonus') : 0);
        $this->gold += $income;
        $beatBoss = $winner === 'a' && isset($opponent['boss']);
        if ($beatBoss) {
            array_push($events, ...$this->dropItems(Rules::BOSS_DROPS, $opponent['boss']['name']));
        }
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
        // the saved runs the player was up against may all have ended before this round: no one is left, so the run is won now
        // rather than after one more fight against a passing squad
        if ($this->rivals !== [] && $this->standing() === []) {
            $this->returnOpponent();
            $this->opponent = [...($this->opponent ?? []), 'taken' => []];
            $this->status = 'won';
            $this->placement = $this->placeOf(null);
            $events[] = new Event('run_end', ['status' => 'won', 'round' => $this->round - 1, 'hp' => $this->hp, 'placement' => $this->placement]);
        }

        return $events;
    }

    /**
     * The units this run fields, with the buffs its Commander, Coach and Sponsor give each: what goes into a fight.
     *
     * @param  ?array<string, array{unit: string, star: int, items?: array<string, string>}>  $board  tile => unit (the board held now unless given)
     * @return list<array{unit: string, hex: string, star: int, items: array<string, string>, bonus: array<string, int>}>
     */
    public function fielded(?array $board = null): array
    {
        return array_map(fn (string $hex, array $u) => ['unit' => $u['unit'], 'hex' => $hex, 'star' => $u['star'], 'items' => $u['items'] ?? [], 'bonus' => $this->commanderBonus($u['unit'])], array_keys($board ?? $this->board), array_values($board ?? $this->board));
    }

    /**
     * What this run's Coach, Sponsor and relics take off every unit it fights (health and attack, in percent), more against a boss.
     *
     * @return array<string, int>
     */
    public function enemyBlock(bool $boss = false): array
    {
        // a Coach that weakens the enemy takes that much health and attack off every unit it fights
        $weaken = $this->effect('enemy_weaken');
        $debuff = $this->pickBlock('enemy');
        // and one that hunts bosses weakens a boss further
        if ($boss) {
            $weaken += $this->effect('boss_weaken');
        }
        if ($weaken > 0) {
            $debuff['hp_pct'] = ($debuff['hp_pct'] ?? 0) - $weaken;
            $debuff['attack_pct'] = ($debuff['attack_pct'] ?? 0) - $weaken;
        }

        return $debuff;
    }

    /**
     * The fight against this round's opponent, played out for a board and walls (the ones held now unless others are
     * given) without changing anything. It is the very fight `ready` has, so it says what would happen.
     *
     * @param  ?array<string, array{unit: string, star: int, items?: array<string, string>}>  $board  tile => unit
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
        $mine = $this->fielded($board);
        $debuff = $this->enemyBlock(isset($opponent['boss']));

        // the run's modifier holds for the other side too (a rival's own units already carry it)
        $shared = ($opponent['owned'] ?? false) || $this->modifier === null ? [] : (Modifiers::default()->find($this->modifier)['bonus'] ?? []);
        $enemy = array_map(function (array $u) use ($debuff, $shared) {
            $bonus = $u['bonus'] ?? [];
            foreach ([...$debuff] as $key => $amount) {
                $bonus[$key] = ($bonus[$key] ?? 0) + $amount;
            }

            foreach ($shared as $key => $amount) {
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
        // a locked shop is kept as it is (what is left of it) for this round, once
        $this->itemDraws = 0;
        if (! $this->shopLocked || ! array_filter($this->shop)) {
            $this->refreshShop();
        }
        $this->shopLocked = false;
        // everyone at the table chooses augments, the made-up players too (their bot takes the best by score)
        if (Rules::isAugmentRound($this->round) && $this->offer === null) {
            $this->offer = Relics::default()->augmentOffer($this->seed, $this->round, $this->relics);
        }
        if ($this->seated) {
            // the table deals the opponent; what is dealt here is the shop, a reward and the camp's visitor
            $this->event = Rules::isEventRound($this->round) ? Events::default()->pick($this->seed, $this->round)['id'] : null;

            return;
        }
        if ($this->headless) {
            return;
        }
        if ($this->rivals !== []) {
            $this->boards = [];
            $this->noteRivalBoards();
            $this->shopRivals();
            foreach ($this->rivals as $i => $r) {
                // a ghost whose run never got this far is out
                if ($r['out'] === null && $r['kind'] === 'ghost' && $this->rivalBoard($r['id']) === null) {
                    $this->rivals[$i]['out'] = $this->round;
                    $this->rivals[$i]['hp'] = 0;
                }
            }
            $this->pairs = Lobby::pairs($this->rivals, $this->seed, $this->round, ! Rules::isBoss($this->round), avoid: $this->opponent['rival'] ?? null);
        }
        if (Rules::isBoss($this->round)) {
            $opponent = self::bossOpponent($this->seed, $this->round, $this->registry);
        } elseif ($this->rivals !== []) {
            // the rival the table pairs the player with; with no one to fight, a passing squad of the round's strength
            $partner = $this->partnerOf(0);
            $board = $partner === null ? null : $this->rivalBoard($partner);
            $opponent = $board !== null
                ? [...$board, 'rival' => $partner]
                : [...BotBoard::build($this->seed, $this->round, $this->registry), 'label' => 'A passing squad', 'rival' => null];
        } else {
            $opponent = $this->source?->ghost($this->round, $this->power(), $this->seed, $this->rating) ?? BotBoard::build($this->seed, $this->round, $this->registry);
        }
        $taken = [];
        foreach ($opponent['owned'] ?? false ? [] : $opponent['units'] as $u) {
            $taken[$u['unit']] = ($taken[$u['unit']] ?? 0) + $this->pool->take($u['unit'], Rules::copies($u['star']));
        }
        $this->opponent = [...$opponent, 'taken' => $taken];
        $this->event = Rules::isEventRound($this->round) ? Events::default()->pick($this->seed, $this->round)['id'] : null;
    }

    /**
     * This round's boss and the board it fields: a beast headlining the round's made-up board, with the boss's own strengths on every
     * unit. A pure function of the seed and the round, so a table deals one boss to everyone.
     *
     * @return array<string, mixed>
     */
    public static function bossOpponent(int $seed, int $round, UnitRegistry $registry): array
    {
        // a boss is a beast headlining the round's made-up board, with the boss's own strengths on every unit; a ghost never
        // stands in for one
        $boss = Relics::default()->bossFor($seed, $round);
        $board = BotBoard::build($seed, $round, $registry);
        // the beast and what the boss brings besides take the places of the weakest units of the round's board (so they change
        // the fight's kind, not its size) and stand where they stood
        $units = $board['units'];
        $brought = [];
        foreach ([$boss['beast'], ...$boss['adds'] ?? []] as $n => $unit) {
            $placed = ['unit' => $unit, 'star' => $n === 0 ? Rules::beastStar($round) : 1];
            $left = array_diff_key($units, $brought);
            if ($left === []) {
                break;
            }
            // the lowest tier, then the lowest star, that is not already one of the boss's own
            $order = array_keys($left);
            usort($order, fn (int $x, int $y) => [$registry->unit($left[$x]['unit'])['tier'], $left[$x]['star'], $x] <=> [$registry->unit($left[$y]['unit'])['tier'], $left[$y]['star'], $y]);
            $at = $order[0];
            $units[$at] = [...$placed, 'hex' => $units[$at]['hex']];
            $brought[$at] = true;
        }
        $opponent = [...$board, 'label' => 'Boss: '.$boss['name'], 'boss' => ['id' => $boss['id'], 'name' => $boss['name'], 'text' => $boss['text'], 'beast' => $boss['beast']],
            'walls' => array_values(array_unique([...$board['walls'], ...BotBoard::bossWalls($seed, $round, $boss['walls'] ?? 0)])),
            'units' => array_map(fn (array $u) => [...$u, 'bonus' => Rules::bossBonus($boss['bonus'], $round, $u['unit'] === $boss['beast'])], $units)];

        return $opponent;
    }

    // --- the other players -----------------------------------------------------------------------------------------

    /** The rivals still in. @return list<array<string, mixed>> */
    public function standing(): array
    {
        return array_values(array_filter($this->rivals, fn (array $r) => $r['out'] === null));
    }

    /** The table, best first (the player is "You"). @return list<array<string, mixed>> */
    public function standings(): array
    {
        if ($this->rivals === []) {
            return [];
        }

        return Lobby::standings($this->rivals, ['name' => 'You', 'hp' => $this->hp, 'out' => $this->status === 'lost' ? $this->round : null, 'wins' => $this->wins, 'losses' => $this->losses]);
    }

    private function placeOf(?int $out): int
    {
        $rows = Lobby::standings($this->rivals, ['name' => 'You', 'hp' => $this->hp, 'out' => $out, 'wins' => $this->wins, 'losses' => $this->losses]);

        return (int) array_search(true, array_column($rows, 'you'), true) + 1;
    }

    private function partnerOf(int $id): ?int
    {
        foreach ($this->pairs as [$a, $b]) {
            if ($a === $id) {
                return $b;
            }
            if ($b === $id) {
                return $a;
            }
        }

        return null;
    }

    /** @return ?array<string, mixed> a rival's board this round, on side B */
    private function rivalBoard(int $id): ?array
    {
        return $this->boards[$id] ??= $this->boardOfRival($id);
    }

    /** @return ?array<string, mixed> */
    private function boardOfRival(int $id): ?array
    {
        $e = $this->engineOf($id);
        if ($e === null || $e->board === []) {
            return Lobby::board($this->rivals[$id - 1], $this->round, $this->registry, $this->source);
        }
        $units = array_map(fn (string $hex, array $u) => ['unit' => $u['unit'], 'hex' => $hex, 'star' => $u['star'], 'items' => $u['items'] ?? [], 'bonus' => $e->commanderBonus($u['unit'])], array_keys($e->board), array_values($e->board));

        // its units are its own, taken out of the pool already
        return [...Lobby::flip(['units' => $units, 'walls' => $e->walls]), 'label' => Lobby::label($this->rivals[$id - 1]), 'owned' => true];
    }

    /** The fights the player is not in, played out: who beat whom, and what it cost the loser. @return list<array{a: int, b: int, winner: string, damage: int}> */
    private function fightOthers(): array
    {
        $out = [];
        foreach ($this->pairs as [$a, $b]) {
            if ($a === 0 || $b === 0 || $b === null) {
                continue;
            }
            $one = $this->rivalBoard($a);
            $two = $this->rivalBoard($b);
            if ($one === null || $two === null) {
                continue;
            }
            $flipped = Lobby::flip($one);
            $map = Arena::standard();
            foreach (array_unique([...$flipped['walls'], ...$two['walls']]) as $edge) {
                [$x, $y] = $this->hexes($edge);
                $map->addWall($x, $y);
            }
            $r = Battle::run($map, $flipped['units'], $two['units'], $this->registry, ($this->seed & 0x7FFFFFFF) + $this->round * 7919 + $a * 31 + $b);
            $tiers = array_sum(array_map(fn (array $s) => $this->registry->unit($s['unit'])['tier'], $r->survivors));
            $out[] = ['a' => $a, 'b' => $b, 'winner' => $r->winner, 'damage' => Rules::fightDamage($this->round, $tiers)];
        }

        return $out;
    }

    private function hitRival(int $id, int $damage): void
    {
        $damage = intdiv($damage * Rules::RIVAL_DAMAGE_PCT, 100);
        $r = &$this->rivals[$id - 1];
        $r['hp'] = Rules::healthAfter($r['hp'], $damage);
        if ($r['hp'] <= 0 && $r['out'] === null) {
            $r['out'] = $this->round;
        }
    }

    /**
     * Put a round's results on the table: who won, who lost how much, who is out.
     *
     * @param  array<string, mixed>  $p  the pending fight
     * @param  array<string, mixed>  $opponent
     * @return list<Event>
     */
    private function settleTable(array $p, array $opponent): array
    {
        if ($this->rivals === []) {
            return [];
        }
        $name = fn (int $id) => $id === 0 ? 'You' : Lobby::label($this->rivals[$id - 1]);
        $results = [];
        $this->wins += $p['winner'] === 'a' ? 1 : 0;
        $this->losses += $p['winner'] === 'b' ? 1 : 0;
        $partner = $opponent['rival'] ?? null;
        /** @var array<int, ?bool> $won who won, by rival id (null for a draw or a bye) */
        $won = [];
        /** @var list<string> $knockouts rivals the player put out this round */
        $knockouts = [];
        /** @var array<int, int> $drops items each rival has won this round */
        $drops = [];
        if ($partner !== null && $p['winner'] !== 'draw') {
            $won[$partner] = $p['winner'] === 'b';
        }
        $results[] = ['a' => 'You', 'b' => $opponent['label'], 'winner' => $p['winner'], 'damage' => $p['winner'] === 'b' ? $p['damage'] : $p['rival_damage']];
        if ($partner !== null) {
            $this->rivals[$partner - 1]['wins'] += $p['winner'] === 'b' ? 1 : 0;
            $this->rivals[$partner - 1]['losses'] += $p['winner'] === 'a' ? 1 : 0;
            if ($p['winner'] === 'a') {
                $this->hitRival($partner, $p['rival_damage']);
                if ($this->rivals[$partner - 1]['out'] === $this->round) {
                    $knockouts[] = Lobby::label($this->rivals[$partner - 1]);
                }
            }
        }
        foreach ($p['others'] as $o) {
            $results[] = ['a' => $name($o['a']), 'b' => $name($o['b']), 'winner' => $o['winner'], 'damage' => $o['winner'] === 'draw' ? 0 : $o['damage']];
            if ($o['winner'] !== 'draw') {
                $won[$o['a']] = $o['winner'] === 'a';
                $won[$o['b']] = $o['winner'] === 'b';
            }
            if ($o['winner'] === 'a' || $o['winner'] === 'b') {
                [$w, $l] = $o['winner'] === 'a' ? [$o['a'], $o['b']] : [$o['b'], $o['a']];
                $this->rivals[$w - 1]['wins']++;
                $this->rivals[$l - 1]['losses']++;
                $this->hitRival($l, $o['damage']);
                if ($this->rivals[$l - 1]['out'] === $this->round) {
                    $drops[$w] = ($drops[$w] ?? 0) + Rules::KNOCKOUT_DROPS;
                }
            }
        }
        // a boss round is every company's headliner: a rival that wins its fight then has beaten one, and its boss drops with it
        if (Rules::isBoss($this->round)) {
            foreach ($won as $id => $did) {
                if ($id !== 0 && $did === true) {
                    $drops[$id] = ($drops[$id] ?? 0) + Rules::BOSS_DROPS;
                }
            }
        }
        foreach ($drops as $id => $count) {
            $e = $this->engineOf($id);
            if ($e !== null && $e->status !== 'out' && $this->rivals[$id - 1]['out'] === null) {
                $e->dropItems($count, 'the table');
            }
        }
        $this->recent = $results;
        $this->closeRivalRounds($won);
        $events = [new Event('standings', ['round' => $this->round, 'results' => $results, 'table' => $this->standings()])];
        foreach ($knockouts as $who) {
            array_push($events, ...$this->dropItems(Rules::KNOCKOUT_DROPS, $who));
        }

        return $events;
    }

    /** A reward or a shop event waiting for an answer comes before any fight. */
    private function assertAnswered(): void
    {
        if ($this->offer !== null) {
            throw new RuleViolation('Choose your reward first.');
        }
        if ($this->event !== null) {
            throw new RuleViolation('Answer the camp\'s visitor first.');
        }
    }

    /** What a choice of the shop event would do to the run right now, or why it cannot be taken. @param  array<string, mixed>  $choice */
    public function eventProblem(array $choice): ?string
    {
        if ($this->gold + ($choice['gold'] ?? 0) < 0) {
            return 'Not enough gold.';
        }
        if (isset($choice['unit_tier']) && $this->freeBench() === null) {
            return 'The bench is full.';
        }

        return null;
    }

    /** @return list<Event> */
    private function chooseEvent(int $index): array
    {
        $event = Events::default()->event($this->event ?? throw new RuleViolation('Nobody is waiting for an answer.'));
        $choice = $event['choices'][$index] ?? throw new RuleViolation('Pick one of the answers on offer.');
        if (($problem = $this->eventProblem($choice)) !== null) {
            throw new RuleViolation($problem);
        }
        $this->event = null;
        $gold = $choice['gold'] ?? 0;
        $won = null;
        if (isset($choice['gamble'])) {
            $won = Rand::draw($this->seed, 800000 + $this->round, 100) < $choice['gamble']['pct'];
            $gold += $won ? $choice['gamble']['win'] : $choice['gamble']['lose'];
        }
        $this->gold = max(0, $this->gold + $gold);
        $this->hp = max(1, min(Rules::START_HP, $this->hp + ($choice['hp'] ?? 0)));
        $this->freeRerolls += $choice['rerolls'] ?? 0;
        $out = [];
        $unit = null;
        if (isset($choice['unit_tier'])) {
            // a random unit of that tier that is still in the pool
            $left = array_keys($this->pool->available($choice['unit_tier']));
            sort($left);
            if ($left !== []) {
                $unit = $left[Rand::draw($this->seed, 810000 + $this->round, count($left))];
                $this->pool->take($unit);
                $this->bench[$this->freeBench()] = ['unit' => $unit, 'star' => 1];
                $out = $this->mergeAll();
            }
        }
        $events = [new Event('event', ['event' => $event['id'], 'choice' => $index, 'gold' => $this->gold, 'hp' => $this->hp, 'unit' => $unit, 'won' => $won])];
        if (($choice['xp'] ?? 0) > 0) {
            array_push($events, ...$this->gainXp($choice['xp']));
        }

        return [...$events, ...$out];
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

    public function toArray(bool $withPool = true): array
    {
        return [
            'seed' => $this->seed, 'draws' => $this->draws, 'round' => $this->round, 'hp' => $this->hp, 'gold' => $this->gold, 'level' => $this->level,
            'xp' => $this->xp, 'streak' => $this->streak, 'shop' => $this->shop, 'bench' => $this->bench, 'board' => $this->board, 'walls' => $this->walls,
            'pool' => $withPool ? $this->pool->toArray() : [], 'headless' => $this->headless, 'seated' => $this->seated, 'opponent' => $this->opponent, 'status' => $this->status, 'history' => $this->history,
            'picks' => $this->picks, 'free_rerolls' => $this->freeRerolls,
            'relics' => $this->relics, 'offer' => $this->offer, 'event' => $this->event, 'rating' => $this->rating, 'difficulty' => $this->difficulty, 'daily' => $this->daily, 'income_penalty' => $this->incomePenalty,
            'stash' => $this->stash, 'item_draws' => $this->itemDraws, 'loot' => $this->loot, 'salvage' => $this->salvage, 'modifier' => $this->modifier, 'shop_locked' => $this->shopLocked, 'rivals' => $this->rivals, 'pairs' => $this->pairs, 'pending' => $this->pending, 'stats' => $this->stats, 'last_stats' => $this->lastStats, 'recent' => $this->recent, 'wins' => $this->wins, 'losses' => $this->losses, 'placement' => $this->placement,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, ?UnitRegistry $registry = null, ?OpponentSource $source = null, ?Pool $pool = null): self
    {
        $registry ??= UnitRegistry::default();
        $run = new self($d['seed'], $pool ?? Pool::fromArray($d['pool'], $registry), $registry);
        $run->headless = $d['headless'] ?? false;
        $run->seated = $d['seated'] ?? false;
        $run->source = $source;
        foreach (['draws', 'round', 'hp', 'gold', 'level', 'xp', 'streak', 'shop', 'bench', 'board', 'walls', 'opponent', 'status', 'history'] as $field) {
            $run->{$field} = $d[$field];
        }
        $run->picks = $d['picks'] ?? null;
        $run->freeRerolls = $d['free_rerolls'] ?? 0;
        $run->relics = $d['relics'] ?? [];
        $run->offer = $d['offer'] ?? null;
        $run->rating = $d['rating'] ?? null;
        $run->difficulty = $d['difficulty'] ?? null;
        $run->daily = $d['daily'] ?? null;
        $run->incomePenalty = $d['income_penalty'] ?? Rules::RIVAL_INCOME_PENALTY;
        $run->event = $d['event'] ?? null;
        $run->stash = $d['stash'] ?? [];
        $run->itemDraws = $d['item_draws'] ?? 0;
        $run->loot = $d['loot'] ?? [];
        $run->modifier = $d['modifier'] ?? null;
        $run->shopLocked = $d['shop_locked'] ?? false;
        foreach (['salvage' => [], 'rivals' => [], 'pairs' => [], 'pending' => null, 'stats' => [], 'recent' => [], 'wins' => 0, 'losses' => 0, 'placement' => null] as $field => $default) {
            $run->{$field} = $d[$field] ?? $default;
        }
        $run->lastStats = $d['last_stats'] ?? [];

        return $run;
    }
}
