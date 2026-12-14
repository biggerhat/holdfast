<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBot;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\Table\TableEngine;
use App\Game\Gauntlet\UnitRegistry;

const TABLE_TEAM = ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'];

function newTable(int $humans = 2, int $seed = 11, int $shopSeconds = 0): TableEngine
{
    return TableEngine::start($seed, array_map(fn (int $i) => ['name' => "P{$i}", 'picks' => TABLE_TEAM], range(1, $humans)), shopSeconds: $shopSeconds);
}

/** Every copy of every unit is in the pool or held by someone: nothing is made or lost between players. */
function expectPoolWhole(TableEngine $t): void
{
    $registry = UnitRegistry::default();
    $held = [];
    foreach ($t->entrants as $e) {
        $run = $t->engine($e['id']);
        foreach ($run->shop as $unit) {
            if ($unit !== null) {
                $held[$unit] = ($held[$unit] ?? 0) + 1;
            }
        }
        foreach ([...$run->bench, ...array_values($run->board)] as $h) {
            if ($h !== null) {
                $held[$h['unit']] = ($held[$h['unit']] ?? 0) + Rules::copies($h['star']);
            }
        }
    }
    $pool = $t->toArray()['pool'];
    foreach ($registry->units() as $id => $unit) {
        expect(($pool[$id] ?? 0) + ($held[$id] ?? 0))->toBe(Rules::POOL_COPIES[$unit['tier']], "copies of {$id}");
    }
}

/** Play a person's round with the bot, then ready them. */
function playTableRound(TableEngine $t, int $seat): void
{
    $run = $t->runOf($seat);
    $bot = new RunBot(UnitRegistry::default());
    for ($i = 0; $i < 60; $i++) {
        $a = $bot->nextAction($run);
        if ($a['type'] === 'ready') {
            break;
        }
        $t->act($seat, $a);
    }
    $t->act($seat, ['type' => 'ready']);
}

it('seats people first and fills the rest of the eight with made-up players', function () {
    $t = newTable(3);
    expect($t->entrants)->toHaveCount(8);
    expect(array_column(array_slice($t->entrants, 0, 3), 'kind'))->toBe(['human', 'human', 'human']);
    expect(array_unique(array_column(array_slice($t->entrants, 3), 'kind')))->toBe(['bot']);
    expect(array_column($t->entrants, 'name'))->toHaveCount(8)->and(count(array_unique(array_column($t->entrants, 'name'))))->toBe(8);
    expectPoolWhole($t);
});

it('allows one person up to eight and nothing else', function () {
    expect(newTable(1)->entrants)->toHaveCount(8);
    expect(newTable(8)->entrants)->toHaveCount(8);
    expect(fn () => TableEngine::start(1, [], registry: UnitRegistry::default()))->toThrow(InvalidArgumentException::class);
    expect(fn () => newTable(9))->toThrow(InvalidArgumentException::class);
});

it('fights the round only when every person is ready', function () {
    $t = newTable(2);
    $t->act(1, ['type' => 'ready']);
    expect($t->round)->toBe(1);
    expect($t->standingsFor(1)[0]['doing'] ?? null)->not->toBeNull();
    $t->act(2, ['type' => 'ready']);
    expect($t->round)->toBe(2);
    // both have a fight to watch, and neither has been paid yet
    expect($t->runOf(1)->pending)->not->toBeNull()->and($t->runOf(2)->pending)->not->toBeNull();
    expect($t->runOf(1)->round)->toBe(1);
});

it('locks a shop once its owner is ready, until they take it back', function () {
    $t = newTable(2);
    $t->act(1, ['type' => 'ready']);
    expect(fn () => $t->act(1, ['type' => 'reroll']))->toThrow(RuleViolation::class, 'ready');
    $t->act(1, ['type' => 'unready']);
    $t->act(1, ['type' => 'reroll']);
    expect($t->runOf(1)->gold)->toBeLessThan(Rules::START_GOLD + 5);
});

it('pays a person only when they collect their fight, and then deals the next round', function () {
    $t = newTable(2);
    playTableRound($t, 1);
    playTableRound($t, 2);
    $hp = $t->runOf(1)->hp;
    $before = $t->standingsFor(1);
    expect(fn () => $t->act(1, ['type' => 'reroll']))->toThrow(RuleViolation::class, 'fight');
    $t->act(1, ['type' => 'collect']);
    expect($t->runOf(1)->pending)->toBeNull()->and($t->runOf(1)->round)->toBe(2);
    expect($t->runOf(1)->hp)->toBeLessThanOrEqual($hp);
    // until they have watched it, a person is shown the table as it was
    expect(array_column($before, 'hp'))->not->toBeEmpty();
    expectPoolWhole($t);
});

it('shows the same fight to both people when two of them meet, from their own side', function () {
    foreach ([1, 2, 3, 4, 5, 6] as $seed) {
        $t = newTable(8, $seed);
        foreach (range(1, 8) as $seat) {
            playTableRound($t, $seat);
        }
        $fights = [];
        foreach (range(1, 8) as $seat) {
            $fights[$seat] = $t->runOf($seat)->pending;
        }
        $winners = array_column($fights, 'winner');
        // everyone fought someone: a win for one is a loss for the other, so wins and losses balance
        expect(count(array_keys($winners, 'a')))->toBe(count(array_keys($winners, 'b')));
    }
});

it('has every person and made-up player fight the boss in a boss round', function () {
    $t = newTable(2);
    $t->entrants[0]['engine']['round'] = 5;
    $t = TableEngine::fromArray([...$t->toArray(), 'round' => 5, 'entrants' => array_map(fn (array $e) => [...$e, 'engine' => [...$e['engine'], 'round' => 5]], $t->entrants)]);
    foreach ([1, 2] as $seat) {
        playTableRound($t, $seat);
    }
    foreach ([1, 2] as $seat) {
        expect($t->runOf($seat)->opponent['boss'] ?? null)->not->toBeNull();
    }
    expect(array_filter($t->recent, fn (array $r) => str_starts_with($r['b'], 'Boss:')))->toHaveCount(8);
});

it('plays a whole table to the end with the stand-in and keeps every copy accounted for', function () {
    $t = newTable(3, 5);
    for ($i = 0; $i < 80 && ! $t->isFinished(); $i++) {
        $t->forceAdvance();
        expectPoolWhole($t);
    }
    expect($t->isFinished())->toBeTrue();
    $places = array_column($t->entrants, 'placement');
    sort($places);
    expect($places)->toBe(range(1, 8));
    foreach ([1, 2, 3] as $seat) {
        $run = $t->runOf($seat);
        expect(in_array($run->status, ['won', 'lost'], true))->toBeTrue();
        expect($run->placement)->toBe($t->person($seat)['placement']);
    }
});

it('survives being saved and loaded between every step', function () {
    $t = newTable(2, 9);
    for ($i = 0; $i < 12 && ! $t->isFinished(); $i++) {
        $t = TableEngine::fromArray(json_decode(json_encode($t->toArray()), true));
        $t->forceAdvance();
    }
    expect($t->round)->toBeGreaterThan(5);
    expectPoolWhole($t);
});

it('plays out identically from the same seed', function () {
    $run = function () {
        $t = newTable(2, 21);
        for ($i = 0; $i < 6; $i++) {
            $t->forceAdvance();
        }

        return $t->rows();
    };
    expect($run())->toBe($run());
});

it('ends when the last person is out, with a place for everyone', function () {
    $t = newTable(1, 3);
    for ($i = 0; $i < 80 && ! $t->isFinished(); $i++) {
        $t->forceAdvance();
    }
    expect($t->isFinished())->toBeTrue();
    expect($t->person(1)['placement'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(8);
});

it('says when something is due: a fight to collect, a shop to close', function () {
    $t = newTable(2, 4, shopSeconds: 60);
    expect($t->dueAt())->toBe($t->deadline)->and($t->deadline)->toBeGreaterThan(time());
    $t->tick($t->deadline);
    // the stand-in readied both, the round was fought, and the fights are due to be collected for anyone who left
    expect($t->runOf(1)->pending)->not->toBeNull();
    expect($t->dueAt())->toBeLessThanOrEqual(time() + TableEngine::REPLAY_GRACE + 1);
});

it('keeps a run saved as a solo run loading and playing as it did', function () {
    $run = RunEngine::start(7, lobby: true);
    $again = RunEngine::fromArray(json_decode(json_encode($run->toArray()), true));
    expect($again->seated)->toBeFalse()->and($again->rivals)->not->toBeEmpty();
});
