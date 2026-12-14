<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Run\BotBoard;
use App\Game\Gauntlet\Run\Events;
use App\Game\Gauntlet\Run\Items;
use App\Game\Gauntlet\Run\Modifiers;
use App\Game\Gauntlet\Run\OpponentSource;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rand;
use App\Game\Gauntlet\Run\Relics;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBot;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/** Every copy of every unit, wherever it is: in the pool, in the shop, on the bench or board, or with this round's opponent. */
function copiesAccountedFor(RunEngine $run): int
{
    $state = $run->toArray();
    $total = array_sum($state['pool']) + count(array_filter($state['shop']));
    foreach ([...$state['bench'], ...array_values($state['board'])] as $held) {
        $total += $held === null ? 0 : Rules::copies($held['star']);
    }

    return $total + array_sum($state['opponent']['taken']);
}

function allCopies(): int
{
    return array_sum(array_map(fn ($u) => Rules::POOL_COPIES[$u['tier']], UnitRegistry::default()->units()));
}

function playRound(RunEngine $run): void
{
    (new RunBotDriver(UnitRegistry::default()))->act($run);
}

it('starts a run in the first round with a shop and an opponent', function () {
    $run = RunEngine::start(7);

    expect($run->round)->toBe(1)->and($run->gold)->toBe(Rules::START_GOLD)->and($run->level)->toBe(Rules::START_LEVEL)->and($run->hp)->toBe(Rules::START_HP)
        ->and($run->shop)->toHaveCount(Rules::SHOP_SIZE)->and(array_filter($run->shop))->not->toBeEmpty()
        ->and($run->opponent['units'])->not->toBeEmpty()
        ->and($run->awaitedSeat())->toBe(1)->and($run->isFinished())->toBeFalse();
});

it('never loses or invents a copy of a unit', function () {
    $run = RunEngine::start(11);
    expect(copiesAccountedFor($run))->toBe(allCopies());

    $run->gold = 40;
    $run->act(1, ['type' => 'buy', 'slot' => 0]);
    $run->act(1, ['type' => 'reroll']);
    $run->act(1, ['type' => 'sell', 'from' => ['zone' => 'bench', 'ref' => 0]]);
    expect(copiesAccountedFor($run))->toBe(allCopies());

    foreach (range(1, 4) as $_) {
        playRound($run);
        expect(copiesAccountedFor($run))->toBe(allCopies());
    }
});

it('buys a unit for its tier onto the bench', function () {
    $run = RunEngine::start(3);
    $unit = $run->shop[0];
    $tier = UnitRegistry::default()->unit($unit)['tier'];
    $run->gold = 10;

    $events = $run->act(1, ['type' => 'buy', 'slot' => 0]);

    expect($run->gold)->toBe(10 - $tier)->and($run->shop[0])->toBeNull()->and($run->bench[0])->toBe(['unit' => $unit, 'star' => 1])->and($events[0]->type)->toBe('buy');
});

it('refuses what the rules refuse', function (array $action, string $message, ?Closure $prepare = null) {
    $run = RunEngine::start(3);
    $prepare?->__invoke($run);

    expect(fn () => $run->act(1, $action))->toThrow(RuleViolation::class, $message);
})->with([
    'a buy with no gold' => [['type' => 'buy', 'slot' => 0], 'costs', fn (RunEngine $r) => $r->gold = 0],
    'a buy from an empty slot' => [['type' => 'buy', 'slot' => 0], 'Nothing to buy', fn (RunEngine $r) => $r->shop[0] = null],
    'a reroll with no gold' => [['type' => 'reroll'], 'reroll costs', fn (RunEngine $r) => $r->gold = 1],
    'experience with no gold' => [['type' => 'buy_xp'], 'Experience costs', fn (RunEngine $r) => $r->gold = 3],
    'selling nothing' => [['type' => 'sell', 'from' => ['zone' => 'bench', 'ref' => 0]], 'nothing there', null],
    'moving nothing' => [['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 0], 'to' => ['zone' => 'board', 'ref' => '0,1']], 'nothing there', null],
    'the other side of the board' => [['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 0], 'to' => ['zone' => 'board', 'ref' => '0,-1']], 'own half', fn (RunEngine $r) => $r->bench[0] = ['unit' => 'husk', 'star' => 1]],
    'an unknown action' => [['type' => 'dance'], 'Unknown action', null],
    'putting up a wall' => [['type' => 'place_wall', 'edge' => '0,1|0,2'], 'Unknown action', null],
]);

it('refuses another seat and a finished run', function () {
    $run = RunEngine::start(3);
    expect(fn () => $run->act(2, ['type' => 'reroll']))->toThrow(RuleViolation::class);

    $run->status = 'lost';
    expect(fn () => $run->act(1, ['type' => 'reroll']))->toThrow(RuleViolation::class, 'over');
});

it('merges three copies into one with a star more, and chains', function () {
    $run = RunEngine::start(3);
    $run->gold = 50;
    $run->shop = ['husk', null, null, null, null];
    $run->bench[0] = ['unit' => 'husk', 'star' => 1];
    $run->bench[1] = ['unit' => 'husk', 'star' => 1];
    $run->bench[2] = ['unit' => 'husk', 'star' => 2];
    $run->bench[3] = ['unit' => 'husk', 'star' => 2];

    $events = $run->act(1, ['type' => 'buy', 'slot' => 0]);

    // 1 + 1 + 1 star-ones make a star-two, which with the two held star-twos makes a star-three
    expect(array_column($events, 'type'))->toContain('merge')
        ->and(array_values(array_filter($run->bench)))->toBe([['unit' => 'husk', 'star' => 3]]);
});

it('lets a full bench buy only the unit that completes a merge', function () {
    $run = RunEngine::start(3);
    $run->gold = 50;
    // two husks and seven others, none of which make a triple among themselves
    $run->bench = array_map(fn ($u) => ['unit' => $u, 'star' => 1], ['husk', 'husk', 'ram-frame', 'ram-frame', 'scout-rifle', 'scout-rifle', 'cutpurse', 'cutpurse', 'skiff-pilot']);
    $run->shop = ['husk', 'thornkeeper', null, null, null];

    expect(fn () => $run->act(1, ['type' => 'buy', 'slot' => 1]))->toThrow(RuleViolation::class, 'bench is full');

    $run->act(1, ['type' => 'buy', 'slot' => 0]);

    expect(collect($run->bench)->filter()->contains(['unit' => 'husk', 'star' => 2]))->toBeTrue()
        ->and(collect($run->bench)->filter()->filter(fn ($b) => $b['unit'] === 'husk' && $b['star'] === 1)->count())->toBe(0);
});

it('sells for everything a unit cost and puts its copies back', function () {
    // a starred unit means nine copies are out of the pool: make that so before selling it
    $state = RunEngine::start(3)->toArray();
    $state['pool']['contract-killer'] = 9;
    $run = RunEngine::fromArray($state);
    $run->bench[0] = ['unit' => 'contract-killer', 'star' => 2];
    $before = 9;
    $gold = $run->gold;

    $run->act(1, ['type' => 'sell', 'from' => ['zone' => 'bench', 'ref' => 0]]);

    expect($run->gold)->toBe($gold + 3 * 3)->and($run->bench[0])->toBeNull()->and($run->toArray()['pool']['contract-killer'])->toBe($before + 3);
});

it('moves units between bench and board, swaps them, and keeps to the room on the board', function () {
    $run = RunEngine::start(3);
    $run->level = 2;
    foreach (['husk', 'cutpurse', 'thornkeeper', 'husk', 'cutpurse', 'thornkeeper'] as $i => $unit) {
        $run->bench[$i] = ['unit' => $unit, 'star' => 1];
    }

    // two fit, and three more may stand there while shopping; the sixth would not
    $tiles = ['0,1', '0,2', '0,3', '-1,1', '-1,2'];
    foreach ([0, 1, 2, 3, 4] as $i) {
        $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => $i], 'to' => ['zone' => 'board', 'ref' => $tiles[$i]]]);
    }
    expect($run->boardRoom())->toBe(2 + Rules::BOARD_OVERFLOW)->and($run->board)->toHaveCount(5);
    expect(fn () => $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 5], 'to' => ['zone' => 'board', 'ref' => '-1,3']]))->toThrow(RuleViolation::class, 'room for 5');

    // onto an occupied tile is a swap, and that is allowed at a full board
    $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 5], 'to' => ['zone' => 'board', 'ref' => '0,1']]);
    expect($run->board['0,1']['unit'])->toBe('thornkeeper')->and($run->bench[5]['unit'])->toBe('husk')->and($run->board)->toHaveCount(5);
});

it('will not fight, or rehearse, with more units on the board than the level holds', function () {
    $run = RunEngine::start(3);
    $run->level = 2;
    foreach (['husk', 'cutpurse', 'thornkeeper'] as $i => $unit) {
        $run->bench[$i] = ['unit' => $unit, 'star' => 1];
        $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => $i], 'to' => ['zone' => 'board', 'ref' => '0,'.($i + 1)]]);
    }
    expect(fn () => $run->act(1, ['type' => 'ready']))->toThrow(RuleViolation::class, 'bench 1 first');
    expect(fn () => $run->act(1, ['type' => 'fight']))->toThrow(RuleViolation::class, 'bench 1 first')->and($run->round)->toBe(1);

    $run->act(1, ['type' => 'move', 'from' => ['zone' => 'board', 'ref' => '0,3'], 'to' => ['zone' => 'bench', 'ref' => 2]]);
    $run->act(1, ['type' => 'ready']);
    expect($run->round)->toBeGreaterThan(1);
});

it('rerolls into a new shop and levels up on bought experience', function () {
    $run = RunEngine::start(3);
    $run->gold = 20;
    $old = $run->shop;

    $run->act(1, ['type' => 'reroll']);
    expect($run->gold)->toBe(18)->and($run->shop)->toHaveCount(5);

    $run->act(1, ['type' => 'buy_xp']);
    // level 2 needs 2 experience; 4 bought is 2 to level up and 2 left over
    expect($run->level)->toBe(3)->and($run->xp)->toBe(2)->and($run->gold)->toBe(14);

    $run->level = Rules::MAX_LEVEL;
    expect(fn () => $run->act(1, ['type' => 'buy_xp']))->toThrow(RuleViolation::class, 'top level');
});

it('fights the opponent when ready, pays out, and starts the next round', function () {
    $run = RunEngine::start(5);
    $run->gold = 23;
    $run->streak = 0;
    $events = $run->act(1, ['type' => 'ready']);

    $fight = collect($events)->firstWhere('type', 'fight');
    expect($fight->data)->toHaveKeys(['round', 'opponent', 'winner', 'damage', 'hp', 'setup', 'events'])
        ->and($run->history)->toHaveCount(1);
    if ($run->isFinished()) {
        return;
    }
    $win = $fight->data['winner'] === 'a';
    $income = Rules::BASE_INCOME + 2 + Rules::streakBonus($run->streak) + ($win ? 1 : 0);
    expect($run->round)->toBe(2)->and($run->gold)->toBe(23 + $income)->and($run->xp + 0)->toBeGreaterThanOrEqual(0);
});

it('loses health to a lost fight and ends the run at zero', function () {
    $run = RunEngine::start(5);

    $run->act(1, ['type' => 'ready']); // an empty board cannot win
    expect($run->history[0]['winner'])->toBe('b')->and($run->hp)->toBeLessThan(Rules::START_HP)->and($run->streak)->toBe(-1);

    $run->act(1, ['type' => 'skip_relic']); // round 2 opens with a choice of augments
    $run->hp = 1;
    $run->act(1, ['type' => 'ready']);
    expect($run->status)->toBe('lost')->and($run->isFinished())->toBeTrue()->and($run->winnerSeat())->toBeNull();
});

it('wins by lasting every round', function () {
    $run = RunEngine::start(5);
    $run->round = Rules::MAX_ROUNDS;
    $run->hp = 999;

    $run->act(1, ['type' => 'ready']);

    expect($run->status)->toBe('won')->and($run->winnerSeat())->toBe(1);
});

it('plays on from a saved run exactly as the uninterrupted run would', function () {
    $registry = UnitRegistry::default();
    $straight = RunEngine::start(21, $registry);
    $saved = RunEngine::start(21, $registry);
    $bot = new RunBotDriver($registry);
    $other = new RunBotDriver($registry);

    foreach (range(1, 3) as $_) {
        $bot->act($straight);
        $other->act($saved);
        // through JSON, as the database keeps it
        $saved = RunEngine::fromArray(json_decode(json_encode($saved->toArray()), true), $registry);
    }
    foreach (range(1, 3) as $_) {
        $bot->act($straight);
        $other->act($saved);
    }

    expect($saved->toArray())->toBe($straight->toArray());
});

it('makes the same opponent for the same seed and round, and a legal one every round', function () {
    $registry = UnitRegistry::default();
    $zone = array_map(fn ($h) => $h->key(), Arena::zone('b'));

    foreach (range(1, Rules::MAX_ROUNDS) as $round) {
        $board = BotBoard::build(99, $round, $registry);
        $level = min(Rules::MAX_LEVEL, Rules::START_LEVEL + intdiv($round, 2));
        $tiles = array_column($board['units'], 'hex');

        expect($board)->toBe(BotBoard::build(99, $round, $registry))
            ->and(count($board['units']))->toBeGreaterThan(0)->toBeLessThanOrEqual($level)
            ->and(array_diff($tiles, $zone))->toBe([])->and(array_unique($tiles))->toHaveCount(count($tiles))
            ->and($board['walls'])->toBe([]);
    }
});

it('does the sums of the economy', function () {
    expect(Rules::interest(0))->toBe(0)->and(Rules::interest(25))->toBe(2)->and(Rules::interest(500))->toBe(5)
        ->and(Rules::streakBonus(1))->toBe(0)->and(Rules::streakBonus(-2))->toBe(1)->and(Rules::streakBonus(5))->toBe(2)->and(Rules::streakBonus(-9))->toBe(3)
        ->and(Rules::sellValue(2, 1))->toBe(2)->and(Rules::sellValue(2, 3))->toBe(18);
});

// --- the Commander, Coach and Sponsor -----------------------------------------------------------------------------

function picked(string $commander = 'warden', string $coach = 'commander', string $sponsor = 'helix-dynamics', int $seed = 3): RunEngine
{
    return RunEngine::start($seed, null, ['commander' => $commander, 'coach' => $coach, 'sponsor' => $sponsor]);
}

it('knows every pick, and every Commander has units of its theme', function () {
    $picks = Picks::default();

    expect($picks->ids('commanders'))->toHaveCount(8)->and($picks->ids('coaches'))->toHaveCount(6)->and($picks->ids('sponsors'))->toHaveCount(6);
    expect(fn () => $picks->find('coaches', 'nobody'))->toThrow(RuleViolation::class);
});

it('refuses a start with a pick that does not exist', function () {
    expect(fn () => picked(coach: 'nobody'))->toThrow(RuleViolation::class);
});

it('gives the Commander\'s cheapest unit to begin with, taken from the pool', function () {
    $run = picked('marksman');

    expect($run->bench[0])->toBe(['unit' => 'scout-rifle', 'star' => 1]);
    expect(picked('aeronaut')->bench[0]['unit'])->toBe('glider');
    // the copy came out of the pool, so the whole run still adds up
    expect(copiesAccountedFor($run))->toBe(allCopies());
});

it('adds the Sponsor\'s starting gold', function () {
    expect(picked(sponsor: 'prometheus-initiative')->gold)->toBe(Rules::START_GOLD + 3);
});

it('pays what the Sponsor says at the end of a round', function (string $sponsor, int $extra) {
    // the same gold and the same lost fight on an empty board, so only the Sponsor differs
    $incomes = [];
    foreach (['galaxy-entertainment' => 'none', $sponsor => 'with'] as $id => $_) {
        $run = picked(sponsor: $id);
        $run->gold = 20;
        $run->act(1, ['type' => 'ready']);
        $incomes[$id] = $run->gold;
    }

    expect($incomes[$sponsor] - $incomes['galaxy-entertainment'])->toBe($extra);
})->with([
    'income' => ['helix-dynamics', 1],
    'interest' => ['frontier-extraction', 0], // 20 gold is only 2 interest, under the usual limit
    'no win bonus for a lost fight' => ['black-ledger', 0],
]);

it('discounts the dear units for Ironclad and keeps the cheap ones the same', function () {
    $run = picked(sponsor: 'ironclad-industries');

    expect($run->unitCost('ram-frame'))->toBe(1)->and($run->unitCost('contract-killer'))->toBe(2)->and($run->unitCost('citadel-cannon'))->toBe(3)->and(RunEngine::start(1)->unitCost('citadel-cannon'))->toBe(4);
});

it('gives the Commander coach one free reroll a round that does not cost gold', function () {
    $run = picked();
    $gold = $run->gold;
    expect($run->rerollCost())->toBe(0);

    $run->act(1, ['type' => 'reroll']);
    expect($run->gold)->toBe($gold)->and($run->rerollCost())->toBe(Rules::REROLL_COST);

    $run->act(1, ['type' => 'reroll']);
    expect($run->gold)->toBe($gold - Rules::REROLL_COST);

    $run->act(1, ['type' => 'ready']);
    expect($run->freeRerolls)->toBe(1);
});

it('makes rerolls cheaper and the board bigger as the Coach says', function () {
    expect(picked(coach: 'machine-oracle')->rerollCost())->toBe(Rules::REROLL_COST - 1)
        ->and(picked(coach: 'celebrity-general')->boardSize())->toBe(Rules::START_LEVEL + 1)
        ->and(RunEngine::start(1)->boardSize())->toBe(Rules::START_LEVEL);
});

it('lets the board hold the extra unit the Coach gives', function () {
    $run = picked(coach: 'celebrity-general', commander: 'warden');
    $state = $run->toArray();
    $state['bench'][1] = ['unit' => 'husk', 'star' => 1];
    $state['bench'][2] = ['unit' => 'cutpurse', 'star' => 1];
    $run = RunEngine::fromArray($state);

    foreach ([0, 1, 2] as $i) {
        $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => $i], 'to' => ['zone' => 'board', 'ref' => '0,'.($i + 1)]]);
    }

    expect($run->board)->toHaveCount(3);
});

it('buffs the Commander\'s theme in the fight', function () {
    $fightOf = function (?array $picks) {
        $run = RunEngine::start(11, null, $picks);
        $state = $run->toArray();
        $state['bench'][0] = ['unit' => 'ram-frame', 'star' => 1];
        $run = RunEngine::fromArray($state);
        $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 0], 'to' => ['zone' => 'board', 'ref' => '0,2']]);

        return collect($run->act(1, ['type' => 'ready']))->firstWhere('type', 'fight')->data['setup'];
    };

    $plain = collect($fightOf(null))->firstWhere('side', 'a');
    $juggernaut = collect($fightOf(['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics']))->firstWhere('side', 'a');
    $other = collect($fightOf(['commander' => 'marksman', 'coach' => 'commander', 'sponsor' => 'helix-dynamics']))->firstWhere('side', 'a');

    // the warden's own theme and everyone buffs a warden unit; the marksman buffs only attack
    $warden = Picks::default()->find('commanders', 'warden');
    $percent = 100 + ($warden['theme']['hp_pct'] ?? 0) + ($warden['all']['hp_pct'] ?? 0);
    expect($juggernaut['max_hp'])->toBe(intdiv($plain['max_hp'] * $percent, 100))->and($other['max_hp'])->toBe($plain['max_hp']);
});

it('draws the Commander\'s theme more often', function () {
    $count = function (?array $picks) {
        $n = 0;
        foreach (range(1, 60) as $seed) {
            $run = RunEngine::start($seed, null, $picks);
            $n += count(array_filter($run->shop, fn ($u) => $u !== null && UnitRegistry::default()->unit($u)['theme'] === 'warden'));
        }

        return $n;
    };

    expect($count(['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics']))->toBeGreaterThan($count(null));
});

it('saves and loads the picks and the free rerolls left', function () {
    $run = picked();
    $run->act(1, ['type' => 'reroll']);

    $loaded = RunEngine::fromArray(json_decode(json_encode($run->toArray()), true));

    expect($loaded->toArray())->toBe($run->toArray())->and($loaded->picks)->toBe(['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics'])->and($loaded->freeRerolls)->toBe(0);
});

it('loads a run saved before picks existed', function () {
    $state = RunEngine::start(4)->toArray();
    unset($state['picks'], $state['free_rerolls']);

    $run = RunEngine::fromArray($state);

    expect($run->picks)->toBeNull()->and($run->effect('income'))->toBe(0)->and($run->freeRerolls)->toBe(0);
});

// --- the opponent curve ----------------------------------------------------------------------------------------------

it('builds the made-up opponent to a power that rises evenly with the round', function () {
    $registry = UnitRegistry::default();
    $tierOf = fn (string $unit) => $registry->unit($unit)['tier'];
    $last = 0;

    foreach (range(1, Rules::MAX_ROUNDS) as $round) {
        $board = BotBoard::build(5, $round, $registry);
        $power = Rules::power($board['units'], $tierOf);

        // close to the target (a step of a unit or star is a few points), and never a lurch from one round to the next
        expect(abs($power - BotBoard::target($round)))->toBeLessThanOrEqual(4, "round {$round}")
            ->and($power - $last)->toBeLessThanOrEqual(8, "round {$round}");
        $last = $power;
    }
    expect(BotBoard::target(30))->toBeGreaterThan(BotBoard::target(1) * 10);
});

it('gives the opponent a unit more every three rounds, up to eight', function () {
    $registry = UnitRegistry::default();

    expect(count(BotBoard::build(5, 1, $registry)['units']))->toBe(Rules::START_LEVEL)
        ->and(count(BotBoard::build(5, 9, $registry)['units']))->toBeLessThanOrEqual(Rules::START_LEVEL + 3)
        ->and(count(BotBoard::build(5, 30, $registry)['units']))->toBe(8);
});

it('does not field a tier the shop only trickles out', function () {
    $registry = UnitRegistry::default();
    foreach (range(1, 12) as $round) {
        $top = max(array_map(fn ($u) => $registry->unit($u['unit'])['tier'], BotBoard::build(9, $round, $registry)['units']));
        // level 5 (round 9) shows tier 4 only 2% of the time, so opponents stop at tier 3 until level 7 (round 15)
        expect($top)->toBeLessThanOrEqual($round >= 15 ? 4 : 3);
    }
});

it('counts each surviving unit once by its tier, however many stars it has', function () {
    $run = RunEngine::start(5);
    $state = $run->toArray();
    $state['opponent']['units'] = [['unit' => 'ram-frame', 'hex' => '0,-1', 'star' => 3]];
    $state['round'] = 4;
    $run = RunEngine::fromArray($state);

    $fight = collect($run->act(1, ['type' => 'ready']))->firstWhere('type', 'fight')->data;

    // a tier-1 unit survived, three stars or not: 2 + round 4 / 3 + 1
    expect($fight['winner'])->toBe('b')->and($fight['damage'])->toBe(Rules::fightDamage(4, 1));
});

it('rehearses the coming fight exactly as it will be played, and changes nothing', function () {
    $run = RunEngine::start(5);
    $state = $run->toArray();
    $state['board'] = ['-3,1' => ['unit' => 'ram-frame', 'star' => 1]];
    $run = RunEngine::fromArray($state);
    $before = $run->toArray();

    $rehearsal = $run->rehearse();
    $other = $run->rehearse(['0,2' => ['unit' => 'ram-frame', 'star' => 1], '1,2' => ['unit' => 'ram-frame', 'star' => 1]]);

    expect($run->toArray())->toBe($before);
    $fight = collect($run->act(1, ['type' => 'ready']))->firstWhere('type', 'fight')->data;
    expect($fight['events'])->toBe($rehearsal->events)->and($other->events)->not->toBe($rehearsal->events);
});

it('has the oracle bot rearrange a board it would lose with, and never do worse than the plain bot', function () {
    $registry = UnitRegistry::default();
    $wins = fn (string $skill) => array_sum(array_map(function (int $seed) use ($registry, $skill) {
        $run = RunEngine::start($seed, $registry);
        $bot = new RunBotDriver($registry, $skill);
        for ($i = 0; $i < 6 && ! $run->isFinished(); $i++) {
            $bot->act($run);
        }

        return count(array_filter($run->history, fn ($h) => $h['winner'] === 'a'));
    }, [11, 12, 13]));

    expect($wins('oracle'))->toBeGreaterThanOrEqual($wins('basic'));
});

it('lets the Commander grow into a veteran: buffs at 150% from round 10 and 200% from round 20', function () {
    expect(Rules::commanderPercent(9))->toBe(100)->and(Rules::commanderPercent(10))->toBe(150)->and(Rules::commanderPercent(19))->toBe(150)->and(Rules::commanderPercent(20))->toBe(200)
        ->and(Rules::commanderRank(1))->toBe(0)->and(Rules::commanderRank(10))->toBe(1)->and(Rules::commanderRank(25))->toBe(2);

    $hp = function (int $round) {
        $state = picked('warden')->toArray();
        $state['round'] = $round;
        $state['board'] = ['0,1' => ['unit' => 'ram-frame', 'star' => 1]];
        $run = RunEngine::fromArray($state);

        return collect($run->rehearse()->setup)->firstWhere('side', 'a')['max_hp'];
    };

    // the Juggernaut's health buff on a warden unit (its theme's and everyone's), then half as much again, then twice
    $warden = Picks::default()->find('commanders', 'warden');
    $buff = ($warden['theme']['hp_pct'] ?? 0) + ($warden['all']['hp_pct'] ?? 0);
    $ram = UnitRegistry::default()->unit('ram-frame')['stats']['hp'];
    expect($hp(1))->toBe(intdiv($ram * (100 + $buff), 100))->and($hp(10))->toBe(intdiv($ram * (100 + intdiv($buff * 150, 100)), 100))->and($hp(20))->toBe(intdiv($ram * (100 + $buff * 2), 100));
});

it('says so when a Commander rises, and only a run with picks has one', function () {
    $round = fn (?array $picks) => (function () use ($picks) {
        $state = RunEngine::start(5, null, $picks)->toArray();
        $state['round'] = 9;

        return collect(RunEngine::fromArray($state)->act(1, ['type' => 'ready']))->pluck('type')->all();
    })();

    expect($round(['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics']))->toContain('commander_rank')
        ->and($round(null))->not->toContain('commander_rank');
});

// --- a weakened enemy ------------------------------------------------------------------------------------------------

it('has the Saboteur weaken every enemy unit in the fight', function () {
    $hp = function (string $coach) {
        $state = picked(coach: $coach)->toArray();
        $state['board'] = ['0,1' => ['unit' => 'ram-frame', 'star' => 1]];

        return collect(RunEngine::fromArray($state)->rehearse()->setup)->firstWhere('side', 'b');
    };

    expect($hp('saboteur')['max_hp'])->toBeLessThan($hp('commander')['max_hp'])->and($hp('saboteur')['max_hp'])->toBe(intdiv($hp('commander')['max_hp'] * (100 + Picks::default()->find('coaches', 'saboteur')['enemy']['hp_pct']), 100));
});

it('names the made-up opponent after a Commander as players know it, never by its internal id', function () {
    $registry = UnitRegistry::default();
    $names = array_column(Picks::default()->all('commanders'), 'name');

    foreach (range(1, 40) as $seed) {
        $label = BotBoard::build($seed, 5, $registry)['label'];
        expect($label)->toEndWith(' squad')->and(substr($label, 0, -6))->toBeIn($names);
    }
    expect($names)->toContain('Juggernaut')->toContain('Bounty Hunter')->not->toContain('Warden')->not->toContain('Marksman');
});

it('draws the same from a seed as from its low 31 bits, and never overflows on the biggest seeds a run can get', function () {
    $biggest = PHP_INT_MAX >> 16;
    foreach ([$biggest, $biggest - 12345, 7 + (1 << 40), 2147483647] as $seed) {
        foreach ([0, 1, 99] as $n) {
            expect(Rand::draw($seed, $n, 1000))->toBe(Rand::draw($seed & 0x7FFFFFFF, $n, 1000));
        }
    }
    // a whole run on the biggest possible seed plays without a float sneaking in
    $run = RunEngine::start($biggest, UnitRegistry::default());
    expect($run->toArray())->toBeArray();
});

it('has the shop bot put its melee units in front of its long-ranged ones before a fight', function () {
    $registry = UnitRegistry::default();
    foreach ([3, 4, 5] as $seed) {
        $run = RunEngine::start($seed, $registry);
        $driver = new RunBotDriver($registry);
        for ($i = 0; $i < 6; $i++) {
            $driver->act($run);
        }
        $bot = new RunBot($registry);
        for ($guard = 0; $guard < 80; $guard++) {
            $action = $bot->nextAction($run);
            if ($action['type'] === 'ready') {
                break;
            }
            $run->act(RunEngine::SEAT, $action);
        }
        $row = fn (string $hex) => Hex::fromKey($hex)->r;
        $melee = [];
        $ranged = [];
        foreach ($run->board as $hex => $held) {
            $range = $registry->unit($held['unit'])['stats']['range'];
            if ($range === 1) {
                $melee[] = $row($hex);
            } elseif ($range >= 3) {
                $ranged[] = $row($hex);
            }
        }
        if ($melee !== [] && $ranged !== []) {
            expect(max($melee))->toBeLessThanOrEqual(max($ranged));
            expect(min($melee))->toBeLessThanOrEqual(min($ranged));
        }
    }
});

it('lets a Coach or Sponsor give your units a bonus and lowers the enemy by an enemy block', function () {
    $setup = function (string $coach, string $sponsor) {
        $state = picked(coach: $coach, sponsor: $sponsor)->toArray();
        $state['board'] = ['0,1' => ['unit' => 'husk', 'star' => 1]];

        return RunEngine::fromArray($state)->rehearse();
    };
    // armor (Ironclad) shows as a smaller first hit on the unit
    $first = fn ($r) => array_values(array_filter($r->events, fn ($e) => $e['type'] === 'damage' && $e['id'] === 1))[0]['amount'];
    expect($first($setup('commander', 'ironclad-industries')))->toBeLessThan($first($setup('commander', 'helix-dynamics')));
    // the Saboteur's armor and health cut: the enemy's armor is lower than with another Coach, so our first hit on it is bigger
    $hit = fn ($r) => array_values(array_filter($r->events, fn ($e) => $e['type'] === 'damage' && $e['id'] !== 1 && ($e['from'] ?? 0) === 1))[0]['amount'];
    expect($hit($setup('saboteur', 'helix-dynamics')))->toBeGreaterThanOrEqual($hit($setup('commander', 'helix-dynamics')));
});

/** A run in round 5 facing a boss that is one weak unit, with a strong board of ours. */
function bossRun(int $seed = 3): RunEngine
{
    $state = picked(seed: $seed)->toArray();
    $state['round'] = 5;
    $state['board'] = ['0,1' => ['unit' => 'the-returned', 'star' => 3], '1,1' => ['unit' => 'swarm-queen', 'star' => 3]];
    $state['opponent'] = ['label' => 'Boss: Test', 'boss' => ['id' => 'ironhide', 'name' => 'Test', 'text' => 'x'], 'walls' => [], 'taken' => [],
        'units' => [['unit' => 'gnat-swarm', 'hex' => '0,-2', 'star' => 1, 'bonus' => ['hp_pct' => 1]]]];

    return RunEngine::fromArray($state);
}

it('makes every fifth round a boss: the round board with the boss strengths on every unit, never a ghost', function () {
    $run = picked(seed: 11);
    $bosses = [];
    for ($round = 1; $round <= Rules::MAX_ROUNDS; $round++) {
        $state = $run->toArray();
        $state['round'] = $round;
        $began = RunEngine::fromArray($state);
        (new ReflectionMethod($began, 'beginRound'))->invoke($began);
        $opp = $began->opponent;
        expect(isset($opp['boss']))->toBe($round % 5 === 0);
        if ($round % 5 === 0) {
            $bosses[] = Relics::default()->bossFor(11, $round)['id'];
        }
    }
    // five or six boss rounds, no boss twice before every one has come
    expect(array_slice($bosses, 0, 5))->toBe(array_values(array_unique(array_slice($bosses, 0, 5))));
    expect(Relics::default()->bossFor(11, 5))->toBe(Relics::default()->bossFor(11, 5));
});

it('pays a choice of three relics for beating a boss, holds the fight until one is taken, and applies it', function () {
    $run = bossRun();
    $events = $run->act(RunEngine::SEAT, ['type' => 'ready']);
    $reward = collect($events)->firstWhere('type', 'reward');
    expect($reward)->not->toBeNull()->and($run->offer)->toHaveCount(3)->and($run->offer)->toBe($reward->data['offer']);

    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'ready']))->toThrow(RuleViolation::class, 'reward');
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'relic', 'index' => 3]))->toThrow(RuleViolation::class);

    $chosen = $run->offer[1];
    $run->act(RunEngine::SEAT, ['type' => 'relic', 'index' => 1]);
    expect($run->relics)->toBe([$chosen])->and($run->offer)->toBeNull();
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'relic', 'index' => 0]))->toThrow(RuleViolation::class);

    // it survives a save and a load
    $again = RunEngine::fromArray($run->toArray());
    expect($again->relics)->toBe([$chosen]);
});

it('takes gold instead of a relic, and offers nothing a run already holds', function () {
    $run = bossRun();
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    $gold = $run->gold;
    $run->act(RunEngine::SEAT, ['type' => 'skip_relic']);
    expect($run->gold)->toBe($gold + Rules::RELIC_SKIP_GOLD)->and($run->relics)->toBe([]);

    $all = array_column(array_filter(Relics::default()->relics(), fn ($r) => ! ($r['augment'] ?? false)), 'id');
    $offer = Relics::default()->offer(1, 5, array_slice($all, 0, count($all) - 2));
    expect($offer)->toHaveCount(2)->and(array_diff($offer, array_slice($all, -2)))->toBe([]);
});

it('gives no reward for losing to a boss', function () {
    $state = bossRun()->toArray();
    $state['board'] = [];
    $state['opponent']['units'] = [['unit' => 'the-returned', 'hex' => '0,-2', 'star' => 3, 'bonus' => ['hp_pct' => 100]]];
    $run = RunEngine::fromArray($state);
    $events = $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect(collect($events)->firstWhere('type', 'reward'))->toBeNull()->and($run->offer)->toBeNull();
});

it('makes a relic act on the fight: armor shows as a smaller first hit, and an enemy relic lowers the enemy', function () {
    $state = picked()->toArray();
    $state['board'] = ['0,1' => ['unit' => 'husk', 'star' => 1]];
    $first = function (array $relics) use ($state) {
        $state['relics'] = $relics;
        $r = RunEngine::fromArray($state)->rehearse();

        return array_values(array_filter($r->events, fn ($e) => $e['type'] === 'damage' && $e['id'] === 1))[0]['amount'];
    };
    expect($first(['plated-core']))->toBeLessThan($first([]));
});

it('reads relics and bosses that are valid and refuses ones that are not', function () {
    expect(Relics::default()->relics())->not->toBeEmpty();
    expect(fn () => new Relics([['id' => 'x', 'name' => 'X', 'text' => 'x', 'bonus' => ['gold' => 1]]], [['id' => 'b', 'name' => 'B', 'text' => 'b', 'bonus' => ['hp_pct' => 1]]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => new Relics([['id' => 'x', 'name' => 'X', 'text' => 'x']], [['id' => 'b', 'name' => 'B', 'text' => 'b', 'bonus' => ['hp_pct' => 1]]]))->toThrow(InvalidArgumentException::class);
});

it('caps what a lost fight costs and never ends a run with health left on the first big hit', function () {
    expect(Rules::fightDamage(4, 1))->toBe(3)->and(Rules::fightDamage(30, 40))->toBe(2 + 6 + Rules::MAX_SURVIVOR_DAMAGE);
    expect(Rules::healthAfter(30, 12))->toBe(18)->and(Rules::healthAfter(9, 31))->toBe(1)->and(Rules::healthAfter(1, 3))->toBe(0)->and(Rules::healthAfter(0, 3))->toBe(0);

    $state = picked()->toArray();
    $state['hp'] = 5;
    $state['round'] = 25;
    $state['board'] = [];
    $state['opponent']['units'] = [['unit' => 'the-returned', 'hex' => '0,-2', 'star' => 3]];
    $run = RunEngine::fromArray($state);
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($run->hp)->toBe(1)->and($run->status)->toBe('shop')->and($run->history[0]['damage'])->toBe(4);
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($run->status)->toBe('lost');
});

it('lets the smart bot test its board against made-up opponents without ever touching the real one', function () {
    $run = picked(seed: 5);
    $bot = new RunBot(UnitRegistry::default(), skill: 'smart');
    $real = $run->opponent;
    for ($i = 0; $i < 80 && $run->round === 1 && ! $run->isFinished(); $i++) {
        $run->act(RunEngine::SEAT, $bot->nextAction($run));
    }
    expect($run->round)->toBe(2)->and($run->history[0]['opponent'])->toBe($real['label']);
});

it('keeps what each kind of unit did, for the last fight and the whole run, and only once a fight is collected', function () {
    $run = RunEngine::start(3);
    $run->bench[0] = ['unit' => 'husk', 'star' => 1];
    $run->act(1, ['type' => 'move', 'from' => ['zone' => 'bench', 'ref' => 0], 'to' => ['zone' => 'board', 'ref' => '0,1']]);
    expect($run->stats)->toBe([]);

    $run->act(1, ['type' => 'fight']);
    expect($run->stats)->toBe([]);
    $run->act(1, ['type' => 'collect']);
    $first = $run->stats['husk:1'];
    expect($first['fights'])->toBe(1)->and($run->lastStats['husk:1'])->toBe($first);

    $again = RunEngine::fromArray($run->toArray());
    expect($again->stats)->toBe($run->stats)->and($again->lastStats)->toBe($run->lastStats);
    $again->act(1, ['type' => 'skip_relic']);
    $again->act(1, ['type' => 'ready']);
    expect($again->stats['husk:1']['fights'])->toBe(2)->and($again->stats['husk:1']['damage'])->toBeGreaterThanOrEqual($first['damage']);
});

/** A run at the start of a round, with that round's opponent and shop event made. */
function atRound(int $round, int $seed = 11, array $change = []): RunEngine
{
    $state = picked(seed: $seed)->toArray();
    $state['round'] = $round;
    foreach ($change as $key => $value) {
        $state[$key] = $value;
    }
    $run = RunEngine::fromArray($state);
    (new ReflectionMethod($run, 'beginRound'))->invoke($run);

    return $run;
}

it('meets someone at the camp in rounds 3, 8, 13 and so on, once each in a run, and refuses a fight before answering', function () {
    $ids = [];
    foreach (range(1, Rules::MAX_ROUNDS) as $round) {
        $run = atRound($round);
        expect($run->event !== null)->toBe(in_array($round, [3, 8, 13, 18, 23, 28], true));
        if ($run->event !== null) {
            $ids[] = $run->event;
        }
    }
    expect($ids)->toHaveCount(6)->and(array_unique($ids))->toHaveCount(6);

    $run = atRound(3);
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'fight']))->toThrow(RuleViolation::class, 'Answer the camp')
        ->and(fn () => $run->act(RunEngine::SEAT, ['type' => 'ready']))->toThrow(RuleViolation::class, 'Answer the camp');
});

it('applies an answer: gold, health, experience, rerolls and a free unit from the pool', function () {
    $answer = function (string $id, int $index, array $change = []) {
        $round = 3;
        $run = atRound($round, 11, $change);
        $state = $run->toArray();
        $state['event'] = $id;
        $run = RunEngine::fromArray($state);
        $before = ['gold' => $run->gold, 'hp' => $run->hp, 'xp' => $run->xp, 'free' => $run->freeRerolls, 'units' => count(array_filter($run->bench))];
        $run->act(RunEngine::SEAT, ['type' => 'event', 'index' => $index]);

        return [$run, $before];
    };

    [$run, $before] = $answer('supply-cache', 0);
    expect($run->gold)->toBe($before['gold'] + 4)->and($run->event)->toBeNull();
    [$run, $before] = $answer('supply-cache', 1);
    expect($run->freeRerolls)->toBe($before['free'] + 3);
    [$run, $before] = $answer('old-veteran', 0, ['hp' => 30]);
    expect($run->hp)->toBe(28)->and($run->xp + ($run->level - 2) * 100)->toBeGreaterThan($before['xp']);
    [$run, $before] = $answer('field-medic', 0, ['hp' => 38]);
    expect($run->hp)->toBe(Rules::START_HP);
    [$run, $before] = $answer('stray-recruit', 0);
    $held = fn (RunEngine $r) => count(array_filter($r->bench)) + count($r->board);
    expect($held($run))->toBe($before['units'] + count(atRound(3)->board) + 1);
    [$run, $before] = $answer('travelling-merchant', 0, ['gold' => 5]);
    expect($run->gold)->toBe(2);
});

it('refuses an answer the player cannot afford or has no bench room for, and a bad index', function () {
    $run = RunEngine::fromArray([...atRound(3, 11, ['gold' => 1])->toArray(), 'event' => 'travelling-merchant']);
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'event', 'index' => 0]))->toThrow(RuleViolation::class, 'Not enough gold')
        ->and(fn () => $run->act(RunEngine::SEAT, ['type' => 'event', 'index' => 7]))->toThrow(RuleViolation::class)
        ->and($run->event)->toBe('travelling-merchant');

    $full = atRound(3, 11, ['gold' => 9, 'bench' => array_fill(0, Rules::BENCH_SIZE, ['unit' => 'husk', 'star' => 1])]);
    $full = RunEngine::fromArray([...$full->toArray(), 'event' => 'stray-recruit']);
    expect(fn () => $full->act(RunEngine::SEAT, ['type' => 'event', 'index' => 0]))->toThrow(RuleViolation::class, 'bench is full');

    $none = RunEngine::fromArray([...atRound(3)->toArray(), 'event' => null]);
    expect(fn () => $none->act(RunEngine::SEAT, ['type' => 'event', 'index' => 0]))->toThrow(RuleViolation::class, 'Nobody');
});

it('rolls a gamble from the seed, so the same run gets the same result', function () {
    $roll = function () {
        $run = RunEngine::fromArray([...atRound(3, 11, ['gold' => 10])->toArray(), 'event' => 'gambler']);
        $run->act(RunEngine::SEAT, ['type' => 'event', 'index' => 0]);

        return $run->gold;
    };

    expect($roll())->toBe($roll())->and([16, 7])->toContain($roll());
});

it('reads events that are valid and refuses ones that are not', function () {
    expect(count(Events::default()->pick(11, 3)['choices']))->toBeGreaterThanOrEqual(2);
    $event = fn (array $choice) => [['id' => 'e', 'name' => 'E', 'text' => 'e', 'choices' => [['label' => 'a', 'text' => 'a', 'gold' => 1], ['label' => 'b', 'text' => 'b', ...$choice]]]];

    expect(new Events($event(['xp' => 1])))->toBeInstanceOf(Events::class)
        ->and(fn () => new Events($event(['power' => 1])))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Events($event(['unit_tier' => 9])))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Events($event(['gamble' => ['pct' => 0, 'win' => 1, 'lose' => 1]])))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Events([['id' => 'e', 'name' => 'E', 'text' => 'e', 'choices' => [['label' => 'a', 'text' => 'a']]]]))->toThrow(InvalidArgumentException::class);
});

it('gives each boss the units and walls its data says, on its own half, the same every time', function () {
    $run = picked(seed: 11);
    foreach ([5, 10, 15, 20, 25, 30] as $round) {
        $state = $run->toArray();
        $state['round'] = $round;
        $make = function () use ($state) {
            $began = RunEngine::fromArray($state);
            (new ReflectionMethod($began, 'beginRound'))->invoke($began);

            return $began->opponent;
        };
        $opp = $make();
        $boss = Relics::default()->bossFor(11, $round);
        $plain = BotBoard::build(11, $round, UnitRegistry::default());

        expect($opp)->toBe($make())
            ->and(count($opp['units']))->toBe(count($plain['units']))
            ->and(count(array_filter(array_column($opp['units'], 'unit'), fn (string $u) => in_array($u, $boss['adds'] ?? [], true))))->toBeGreaterThanOrEqual(count($boss['adds'] ?? []))
            ->and(count(array_unique(array_column($opp['units'], 'hex'))))->toBe(count($opp['units']))
            ->and(count($opp['walls']))->toBeGreaterThanOrEqual($boss['walls'] ?? 0);
    }
});

it('refuses a boss that adds a unit that does not exist or too much, or has no beast to lead it', function () {
    $relic = [['id' => 'x', 'name' => 'X', 'text' => 'x', 'bonus' => ['hp_pct' => 1]]];
    $boss = fn (array $more) => [['id' => 'b', 'name' => 'B', 'beast' => 'ironhide', 'text' => 'b', 'bonus' => ['hp_pct' => 1], ...$more]];

    expect(fn () => new Relics($relic, $boss(['beast' => 'husk'])))->toThrow(InvalidArgumentException::class, 'beast')
        ->and(fn () => new Relics($relic, $boss(['beast' => null])))->toThrow(InvalidArgumentException::class, 'beast');

    expect(fn () => new Relics($relic, $boss(['adds' => ['not-a-unit']])))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Relics($relic, $boss(['adds' => ['husk', 'husk', 'husk', 'husk']])))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Relics($relic, $boss(['walls' => 9])))->toThrow(InvalidArgumentException::class)
        ->and(new Relics($relic, $boss(['adds' => ['husk'], 'walls' => 2])))->toBeInstanceOf(Relics::class);
});

it('plays whole runs with the merge-seeking bot, ends them, and keeps the ledger of every fight', function () {
    $registry = UnitRegistry::default();
    $run = RunEngine::start(11, $registry, lobby: true);
    $bot = new RunBotDriver($registry, 'stars');
    for ($guard = 0; ! $run->isFinished() && $guard < Rules::MAX_ROUNDS + 5; $guard++) {
        $bot->act($run);
    }

    expect($run->isFinished())->toBeTrue()
        ->and(max(array_column($run->stats, 'fights')))->toBeGreaterThan(0)
        ->and(array_sum(array_column($run->stats, 'damage')))->toBeGreaterThan(0);
});

it('remembers the player\'s rating through a saved run, and asks the source for boards near it', function () {
    $asked = [];
    $source = new class($asked) implements OpponentSource
    {
        public function __construct(public array &$asked) {}

        public function ghost(int $round, int $power, int $seed, ?int $rating = null): ?array
        {
            $this->asked[] = ['ghost', $rating];

            return null;
        }

        public function rivals(int $count, int $seed, ?int $rating = null): array
        {
            $this->asked[] = ['rivals', $rating];

            return [];
        }

        public function rival(int $game, int $round): ?array
        {
            return null;
        }
    };

    $run = RunEngine::start(5, null, null, $source, lobby: true, rating: 135);
    expect($run->rating)->toBe(135)->and(RunEngine::fromArray($run->toArray())->rating)->toBe(135)
        // the table is made-up players only: saved runs are not asked for
        ->and($asked)->not->toContain(['rivals', 135]);
    $solo = RunEngine::start(5, null, null, $source, rating: 90);
    expect($asked)->toContain(['ghost', 90]);
});

it('takes places off the bench for the Celebrity General in return for a bigger board', function () {
    $plain = picked();
    $general = picked(coach: 'celebrity-general');

    expect(count($general->bench))->toBe(Rules::BENCH_SIZE - 3)->and(count($plain->bench))->toBe(Rules::BENCH_SIZE)
        ->and($general->boardSize())->toBe($plain->boardSize() + 1)
        ->and(RunEngine::fromArray($general->toArray())->bench)->toHaveCount(Rules::BENCH_SIZE - 3);
});

it('weakens a boss further for the Saboteur than an ordinary opponent', function () {
    $saboteur = picked(coach: 'saboteur');
    $boss = ['label' => 'Boss', 'boss' => ['id' => 'b'], 'units' => [['unit' => 'ram-frame', 'hex' => '0,-1', 'star' => 1]], 'walls' => []];
    $plain = [...$boss, 'boss' => null];
    unset($plain['boss']);

    $vsBoss = $saboteur->rehearse(against: $boss)->setup;
    $vsOther = $saboteur->rehearse(against: $plain)->setup;
    $hp = fn (array $setup) => collect($setup)->firstWhere('side', 'b')['max_hp'];

    expect($hp($vsBoss))->toBeLessThan($hp($vsOther));
});

it('gives the Ghost Operator an ambush and the Machine Oracle foresight', function () {
    $ghost = Picks::default()->find('coaches', 'ghost-operator');
    $oracle = Picks::default()->find('coaches', 'machine-oracle');

    expect($ghost['enemy'])->toBe(['opening_stun' => 6])->and($ghost['bonus'])->toHaveKey('opening_haste')
        ->and($oracle['bonus'])->toBe(['evade_pct' => 25])->and($oracle['effects'])->not->toHaveKey('extra_wall');

    $run = picked(coach: 'machine-oracle');
    expect($run->bonusFor())->toMatchArray(['evade_pct' => 25]);
});

it('lets a Gravimetrist make a 2-star from two copies, taking the third from the pool', function () {
    $held = fn (string $coach) => (function () use ($coach) {
        $state = picked(coach: $coach)->toArray();
        $state['shop'] = ['husk', null, null, null, null];
        $state['bench'][0] = ['unit' => 'husk', 'star' => 1];
        $state['gold'] = 20;
        $run = RunEngine::fromArray($state);
        $pool = $run->toArray()['pool']['husk'] ?? null;
        $run->act(1, ['type' => 'buy', 'slot' => 0]);

        return [$run, $pool];
    })();

    [$fusion, $before] = $held('gravimetrist');
    [$plain] = $held('commander');
    $stars = fn (RunEngine $r) => array_values(array_filter(array_map(fn ($u) => $u['star'] ?? null, [...$r->bench, ...array_values($r->board)])));

    expect($stars($fusion))->toBe([2])->and($stars($plain))->toBe([1, 1])
        // the third copy came out of the pool
        ->and($fusion->toArray()['pool']['husk'])->toBe($before - 1);
});

it('sells a Machine Oracle what fallen rivals gave back for 1 less', function () {
    $run = picked(coach: 'machine-oracle');
    $tier = fn (string $u) => $run->unitCost($u);
    $base = $tier('husk');
    $run->salvage = ['husk' => 2];

    expect($run->unitCost('husk'))->toBe(max(1, $base - 1))->and($run->unitCost('ram-frame'))->toBe($tier('ram-frame'));
    $run->salvage = [];
    expect($run->unitCost('husk'))->toBe($base);
});

it('gives Helix Dynamics health for each loss in a row, up to three', function () {
    $run = picked(sponsor: 'helix-dynamics');
    $hp = function (int $streak) use ($run) {
        $run->streak = $streak;

        return (new ReflectionMethod($run, 'commanderBonus'))->invoke($run, 'husk')['hp_pct'] ?? 0;
    };
    $none = $hp(0);

    expect($hp(-1))->toBe($none + 4)->and($hp(-3))->toBe($none + 12)->and($hp(-7))->toBe($none + 12)->and($hp(2))->toBe($none);
});

// --- augments, run modifiers and the shop lock ------------------------------------------------------------------------

it('offers three augments at the start of rounds 2, 7, 12 and 17, that stay for the run and count as effects', function () {
    $run = picked();
    $run->act(1, ['type' => 'ready']);
    $offer = $run->offer;

    expect($run->round)->toBe(2)->and($offer)->toHaveCount(3)
        ->and(array_filter($offer, fn ($id) => ! (Relics::default()->relic($id)['augment'] ?? false)))->toBe([])
        ->and(fn () => $run->act(1, ['type' => 'ready']))->toThrow(RuleViolation::class, 'reward');

    $run->act(1, ['type' => 'relic', 'index' => 0]);
    expect($run->relics)->toBe([$offer[0]])->and($run->offer)->toBeNull()
        // a later boss never offers an augment
        ->and(array_filter(Relics::default()->offer(1, 5, []), fn ($id) => Relics::default()->relic($id)['augment'] ?? false))->toBe([])
        ->and(Relics::default()->augmentOffer(1, 7, []))->not->toBe(Relics::default()->augmentOffer(1, 12, []));
    expect(Rules::AUGMENT_ROUNDS)->each->not->toBeIn([3, 5, 8, 10, 13, 15]);
});

it('counts an augment\'s effects and bonus', function () {
    $run = picked();
    $base = $run->effect('xp_round');
    $run->relics = ['night-school'];
    expect($run->effect('xp_round'))->toBe($base + 2);

    $before = $run->bonusFor();
    $run->relics = ['berserkers'];
    expect($run->bonusFor()['attack_pct'])->toBe(($before['attack_pct'] ?? 0) + 14)->and($run->bonusFor()['armor'])->toBe(($before['armor'] ?? 0) - 6);
});

it('gives every run a modifier from its seed that holds for the rivals too, and still loads a run saved without one', function () {
    $run = RunEngine::start(7, null, ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics'], null, true);
    expect($run->modifier)->toBe(Modifiers::default()->idFor(7))
        ->and(RunEngine::start(7)->modifier)->toBe($run->modifier);

    $state = $run->toArray();
    unset($state['modifier'], $state['shop_locked']);
    $old = RunEngine::fromArray($state);
    expect($old->modifier)->toBeNull()->and($old->shopLocked)->toBeFalse();

    // each modifier's bonus reaches your own units
    $mod = Modifiers::default()->find('quick-draw');
    $state = picked()->toArray();
    $state['modifier'] = 'quick-draw';
    expect(RunEngine::fromArray($state)->bonusFor())->toMatchArray($mod['bonus']);
});

it('keeps a locked shop for the next round once, and gives the copies it holds back otherwise', function () {
    $run = picked();
    $shop = $run->shop;
    $run->act(1, ['type' => 'lock_shop']);
    expect($run->shopLocked)->toBeTrue();
    $run->act(1, ['type' => 'ready']);
    expect($run->shop)->toBe($shop)->and($run->shopLocked)->toBeFalse();
    $run->act(1, ['type' => 'skip_relic']);
    $run->act(1, ['type' => 'ready']);
    expect($run->shop)->not->toBe($shop);

    $run->act(1, ['type' => 'lock_shop']);
    $run->act(1, ['type' => 'lock_shop']);
    expect($run->shopLocked)->toBeFalse();
});

// --- items ---------------------------------------------------------------------------------------------------------

function withHusk(array $change = []): RunEngine
{
    $state = picked()->toArray();
    $state['board'] = ['0,1' => ['unit' => 'husk', 'star' => 1]];
    $state['gold'] = 20;

    return RunEngine::fromArray([...$state, ...$change]);
}

it('sells no items, puts one of each slot on a unit, and swaps what is worn', function () {
    $run = withHusk(['stash' => ['plasma-blade', 'plate-vest']]);
    expect(fn () => $run->act(1, ['type' => 'buy_item', 'slot' => 0]))->toThrow(RuleViolation::class);

    $run->act(1, ['type' => 'equip', 'item' => 0, 'to' => ['zone' => 'board', 'ref' => '0,1']]);
    $run->act(1, ['type' => 'equip', 'item' => 0, 'to' => ['zone' => 'board', 'ref' => '0,1']]);
    expect($run->board['0,1']['items'])->toBe(['weapon' => 'plasma-blade', 'armor' => 'plate-vest'])->and($run->stash)->toBe([]);

    $run->stash = ['rapid-coil'];
    $run->act(1, ['type' => 'equip', 'item' => 0, 'to' => ['zone' => 'board', 'ref' => '0,1']]);
    expect($run->board['0,1']['items']['weapon'])->toBe('rapid-coil')->and($run->stash)->toBe(['plasma-blade']);

    $run->act(1, ['type' => 'unequip', 'from' => ['zone' => 'board', 'ref' => '0,1'], 'itemSlot' => 'armor']);
    expect($run->stash)->toBe(['plasma-blade', 'plate-vest'])->and(isset($run->board['0,1']['items']['armor']))->toBeFalse();

    $run->act(1, ['type' => 'sell_item', 'item' => 0]);
    expect($run->stash)->toBe(['plate-vest'])->and($run->gold)->toBe(20 + Rules::ITEM_SELL);

    $again = RunEngine::fromArray($run->toArray());
    expect($again->board['0,1']['items'])->toBe($run->board['0,1']['items'])->and($again->stash)->toBe($run->stash);
});

it('refuses a full stash, an empty tile and a unit sold with its gear lost', function () {
    $run = withHusk(['stash' => array_fill(0, Rules::STASH_SIZE, 'plate-vest')]);
    expect(fn () => $run->act(1, ['type' => 'equip', 'item' => 0, 'to' => ['zone' => 'board', 'ref' => '1,1']]))->toThrow(RuleViolation::class, 'no unit');

    $run = withHusk();
    $run->stash = ['plasma-blade'];
    $run->act(1, ['type' => 'equip', 'item' => 0, 'to' => ['zone' => 'board', 'ref' => '0,1']]);
    $run->act(1, ['type' => 'sell', 'from' => ['zone' => 'board', 'ref' => '0,1']]);
    expect($run->stash)->toBe(['plasma-blade']);
});

it('keeps the gear of the copies a merge joins, and sends what does not fit to the stash', function () {
    $state = picked()->toArray();
    $state['bench'][0] = ['unit' => 'husk', 'star' => 1, 'items' => ['weapon' => 'plasma-blade', 'armor' => 'plate-vest']];
    $state['bench'][1] = ['unit' => 'husk', 'star' => 1, 'items' => ['weapon' => 'rapid-coil']];
    $state['bench'][2] = ['unit' => 'husk', 'star' => 1];
    $run = RunEngine::fromArray($state);
    $reflect = new ReflectionMethod($run, 'mergeAll');
    $reflect->invoke($run);
    $held = array_values(array_filter($run->bench));

    expect($held)->toHaveCount(1)->and($held[0]['star'])->toBe(2)->and($held[0]['items'])->toBe(['weapon' => 'plasma-blade', 'armor' => 'plate-vest'])->and($run->stash)->toBe(['rapid-coil']);
});

it('has every item in a slot, with a bonus the battle understands', function () {
    $items = Items::default()->all();
    expect(count($items))->toBeGreaterThanOrEqual(18);
    foreach (Items::SLOTS as $slot) {
        expect(count(array_filter($items, fn ($i) => $i['slot'] === $slot)))->toBeGreaterThanOrEqual(6);
    }
    expect(Items::default()->bonusOf(['weapon' => 'plasma-blade', 'armor' => 'plate-vest']))->toBe(['attack_pct' => 12, 'armor' => 10, 'hp_pct' => 4]);
});

// --- item drops ------------------------------------------------------------------------------------------------------

it('drops items for beating a boss, the same ones for the same seed, and sells what a full stash cannot hold', function () {
    $run = bossRun();
    $events = $run->act(RunEngine::SEAT, ['type' => 'ready']);
    $loot = collect($events)->firstWhere('type', 'loot');
    expect($loot)->not->toBeNull()->and($loot->data['from'])->toBe('Test')->and($run->stash)->toHaveCount(Rules::BOSS_DROPS)
        ->and($run->loot)->toBe([['from' => 'Test', 'items' => $run->stash, 'sold' => []]]);
    $again = bossRun();
    $again->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($again->stash)->toBe($run->stash);
    expect(RunEngine::fromArray($run->toArray())->loot)->toBe($run->loot);

    $full = bossRun();
    $full->stash = array_fill(0, Rules::STASH_SIZE, 'plate-vest');
    $gold = $full->gold;
    $full->dropItems(2, 'Test');
    expect($full->stash)->toHaveCount(Rules::STASH_SIZE)->and($full->gold)->toBe($gold + 2 * Rules::ITEM_SELL)->and($full->loot[0]['sold'])->toHaveCount(2);
});

it('drops nothing for losing to a boss, and the shop sells no items', function () {
    $state = bossRun()->toArray();
    $state['board'] = ['0,1' => ['unit' => 'husk', 'star' => 1]];
    $state['opponent']['units'] = [['unit' => 'the-returned', 'hex' => '0,-2', 'star' => 3, 'bonus' => []]];
    $run = RunEngine::fromArray($state);
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($run->stash)->toBe([])->and($run->loot)->toBe([])->and($run->toArray())->not->toHaveKey('armory');
});

it('leads every boss board with its beast, which is never in the pool, a shop or a made-up board', function () {
    $registry = UnitRegistry::default();
    expect($registry->beasts())->toHaveCount(9)
        ->and(array_intersect_key($registry->beasts(), $registry->units()))->toBe([])
        ->and($registry->unit('wellmaw')['name'])->toBe('The Wellmaw');
    foreach ([5, 10, 15, 20, 25, 30] as $round) {
        $run = atRound($round);
        $boss = Relics::default()->bossFor(11, $round);
        $beasts = array_values(array_filter($run->opponent['units'], fn (array $u) => $u['unit'] === $boss['beast']));
        expect($beasts)->toHaveCount(1)
            ->and($beasts[0]['star'])->toBe($round >= Rules::BEAST_TWO_STARS ? 2 : 1)
            ->and($beasts[0]['bonus']['hp_pct'])->toBe((Rules::bossBonus($boss['bonus'], $round)['hp_pct'] ?? 0) + Rules::BEAST_BONUS_PCT)
            ->and($run->opponent['boss']['beast'])->toBe($boss['beast'])
            ->and($run->opponent['taken'][$boss['beast']] ?? 0)->toBe(0);
        expect(array_intersect(array_filter($run->shop), array_keys($registry->beasts())))->toBe([]);
    }
});
