<?php

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\BotBoard;
use App\Game\Gauntlet\Run\Lobby;
use App\Game\Gauntlet\Run\OpponentSource;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;

const LOBBY_PICKS = ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics'];

function lobbyRun(int $seed = 7, ?OpponentSource $source = null): RunEngine
{
    return RunEngine::start($seed, null, LOBBY_PICKS, $source, lobby: true);
}

/** Saved runs that only got as far as the rounds named for each game id. */
function savedRuns(array $reached): OpponentSource
{
    return new class($reached) implements OpponentSource
    {
        public function __construct(private array $reached) {}

        public function ghost(int $round, int $power, int $seed): ?array
        {
            return null;
        }

        public function rivals(int $count, int $seed): array
        {
            return array_map(fn (int $game) => ['game' => $game, 'name' => "Saved {$game}", 'commander' => 'Shade'], array_slice(array_keys($this->reached), 0, $count));
        }

        public function rival(int $game, int $round): ?array
        {
            return $round > ($this->reached[$game] ?? 0) ? null : [...BotBoard::build($game * 13, $round, UnitRegistry::default()), 'ghost' => $game];
        }
    };
}

it('seats the player with seven others, each with a name, and keeps them the whole run', function () {
    $run = lobbyRun();
    expect($run->rivals)->toHaveCount(7)->and(array_unique(array_column($run->rivals, 'name')))->toHaveCount(7);
    expect($run->standings())->toHaveCount(8)->and(array_column($run->standings(), 'hp'))->each->toBe(Rules::START_HP);

    $names = array_column($run->rivals, 'name');
    (new RunBotDriver(UnitRegistry::default()))->act($run);
    expect(array_column($run->rivals, 'name'))->toBe($names)->and($run->round)->toBe(2);
});

it('pairs everyone still in every round, the player included, with a bye only for an odd one out', function () {
    $run = lobbyRun();
    $ids = fn () => collect($run->pairs)->flatten()->filter(fn ($id) => $id !== null)->sort()->values()->all();
    expect($ids())->toBe([0, 1, 2, 3, 4, 5, 6, 7]);
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect(count($run->pairs))->toBeGreaterThan(0);
    // the opponent is the partner's board, named for it
    $partner = collect($run->pairs)->first(fn ($p) => in_array(0, $p, true));
    $other = $partner[0] === 0 ? $partner[1] : $partner[0];
    expect($other === null ? $run->opponent['label'] : $run->opponent['label'])->toBe($other === null ? 'A passing squad' : Lobby::label($run->rivals[$other - 1]));
});

it('plays a fight without paying it out: health, gold, round, streak and the table wait for collect', function () {
    $run = lobbyRun();
    $before = [$run->hp, $run->gold, $run->round, $run->streak, $run->standings(), count($run->history)];
    $events = $run->act(RunEngine::SEAT, ['type' => 'fight']);
    expect(collect($events)->pluck('type')->all())->toContain('fight')->and([$run->hp, $run->gold, $run->round, $run->streak, $run->standings(), count($run->history)])->toBe($before);
    expect($run->pending)->not->toBeNull();

    // nothing else may be done while it is waiting to be watched
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'reroll']))->toThrow(RuleViolation::class, 'Watch the fight first');
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'fight']))->toThrow(RuleViolation::class);
    // it survives being saved and loaded
    $again = RunEngine::fromArray($run->toArray());
    expect($again->pending)->toBe($run->pending);

    $events = $run->act(RunEngine::SEAT, ['type' => 'collect']);
    expect(collect($events)->pluck('type')->all())->toContain('standings')->and($run->round)->toBe(2)->and($run->pending)->toBeNull()->and($run->gold)->toBeGreaterThan(0);
    expect(count($run->history))->toBe(1);
    expect(fn () => $run->act(RunEngine::SEAT, ['type' => 'collect']))->toThrow(RuleViolation::class);
});

it('gives the same result whether a fight is played and collected in two steps or with ready', function () {
    $one = lobbyRun(9);
    $two = lobbyRun(9);
    $one->act(RunEngine::SEAT, ['type' => 'ready']);
    $two->act(RunEngine::SEAT, ['type' => 'fight']);
    $two->act(RunEngine::SEAT, ['type' => 'collect']);
    expect($two->toArray())->toBe($one->toArray());
});

it('keeps saved runs as rivals, and puts one out when its run never got as far as the round', function () {
    $run = lobbyRun(5, savedRuns([101 => 2, 102 => 30, 103 => 30]));
    expect(collect($run->rivals)->where('kind', 'ghost')->count())->toBe(3)->and(collect($run->rivals)->where('kind', 'bot')->count())->toBe(4);

    $bot = new RunBotDriver(UnitRegistry::default());
    while ($run->round < 4 && ! $run->isFinished()) {
        $bot->act($run);
    }
    $short = collect($run->rivals)->firstWhere('game', 101);
    expect($short['out'])->toBe(3)->and($short['hp'])->toBe(0);
    expect(collect($run->rivals)->firstWhere('game', 102)['out'])->not->toBe(3);
});

it('ends a run won when the player is the last one left, and says where it finished', function () {
    $run = lobbyRun(5);
    foreach ($run->rivals as $i => $r) {
        $run->rivals[$i]['out'] = 2;
        $run->rivals[$i]['hp'] = 0;
    }
    $run->pairs = Lobby::pairs($run->rivals, $run->seed, $run->round, true);
    $events = $run->act(RunEngine::SEAT, ['type' => 'ready']);
    $end = collect($events)->firstWhere('type', 'run_end');
    expect($end->data['status'])->toBe('won')->and($end->data['placement'])->toBe(1)->and($run->placement)->toBe(1);
});

it('places a player who is out below everyone still in, and above those who went out sooner', function () {
    $run = lobbyRun(5);
    $run->hp = 1;
    $run->board = [];
    $run->rivals[0]['out'] = 3;
    $run->rivals[1]['out'] = 9;
    $run->round = 6;
    $run->opponent = [...BotBoard::build(1, 6, UnitRegistry::default()), 'rival' => null];
    $events = $run->act(RunEngine::SEAT, ['type' => 'ready']);
    $end = collect($events)->firstWhere('type', 'run_end');
    // five rivals are still in and one went out later (round 9): the player is 7th, ahead of the one out in round 3
    expect($end->data['status'])->toBe('lost')->and($end->data['placement'])->toBe(7);
});

it('plays whole lobby runs to an end, and the table is ordered best first', function () {
    foreach ([1, 2, 3] as $s) {
        $run = lobbyRun($s * 31);
        $bot = new RunBotDriver(UnitRegistry::default());
        for ($i = 0; $i < 40 && ! $run->isFinished(); $i++) {
            $bot->act($run);
        }
        expect($run->isFinished())->toBeTrue()->and($run->placement)->toBeBetween(1, 8);
        $table = $run->standings();
        expect(array_search(true, array_column($table, 'you'), true) + 1)->toBe($run->placement);
    }
});

it('still plays a run saved before lobbies one opponent at a time', function () {
    $state = lobbyRun()->toArray();
    foreach (['rivals', 'pairs', 'pending', 'recent', 'wins', 'losses', 'placement'] as $key) {
        unset($state[$key]);
    }
    $run = RunEngine::fromArray($state);
    expect($run->rivals)->toBe([])->and($run->standings())->toBe([]);
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($run->round)->toBe(2);
});

it('ends a run won as soon as the saved runs it faces have all ended, not one fight later', function () {
    $run = lobbyRun(5, savedRuns(array_fill_keys(range(101, 107), 2)));
    expect(collect($run->rivals)->where('kind', 'ghost')->count())->toBe(7);

    $bot = new RunBotDriver(UnitRegistry::default());
    for ($guard = 0; ! $run->isFinished() && $guard < 12; $guard++) {
        $bot->act($run);
    }
    $events = $bot->takeEvents();
    $end = collect($events)->firstWhere('type', 'run_end');

    // the player is alive at round 3 (every saved run ended at 2): the run is over then, with no third fight
    if ($run->hp > 0) {
        expect($run->status)->toBe('won')->and($run->round)->toBeLessThanOrEqual(3)->and($end->data['placement'])->toBe(1)->and($run->history)->toHaveCount(2);
    }
});
