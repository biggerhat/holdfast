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

        public function ghost(int $round, int $power, int $seed, ?int $rating = null): ?array
        {
            return null;
        }

        public function rivals(int $count, int $seed, ?int $rating = null): array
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

it('seats only made-up players who shop from the run\'s pool, even when saved runs exist', function () {
    $run = lobbyRun(5, savedRuns([101 => 30, 102 => 30, 103 => 30]));
    expect(collect($run->rivals)->pluck('kind')->unique()->all())->toBe(['bot'])
        ->and(collect($run->rivals)->every(fn (array $r) => isset($r['engine'])))->toBeTrue();
});

/** A run saved when saved runs still sat at the table: the first $count rivals are those runs (reaching the given rounds). */
function withSavedRivals(int $seed, array $reached): RunEngine
{
    $state = lobbyRun($seed)->toArray();
    foreach (array_keys($reached) as $i => $game) {
        $r = $state['rivals'][$i];
        unset($r['engine'], $r['skill']);
        $state['rivals'][$i] = [...$r, 'kind' => 'ghost', 'game' => $game, 'name' => "Saved {$game}"];
    }

    return RunEngine::fromArray($state, null, savedRuns($reached));
}

it('still plays a run saved with saved runs as rivals, and puts one out when its run never got as far as the round', function () {
    $run = withSavedRivals(5, [101 => 2, 102 => 30, 103 => 30]);
    expect(collect($run->rivals)->where('kind', 'ghost')->count())->toBe(3);

    $bot = new RunBotDriver(UnitRegistry::default());
    while ($run->round < 4 && ! $run->isFinished()) {
        $bot->act($run);
    }
    $short = collect($run->rivals)->firstWhere('game', 101);
    expect($short['out'])->toBe(3)->and($short['hp'])->toBe(0);
    expect(collect($run->rivals)->firstWhere('game', 102)['out'])->not->toBe(3);
});

it('meets a different rival from one round to the next, and never the same one twice running while others are left', function () {
    $run = lobbyRun(3);
    $bot = new RunBotDriver(UnitRegistry::default());
    for ($i = 0; $i < 12 && ! $run->isFinished(); $i++) {
        $bot->act($run);
    }
    $met = array_values(array_filter(array_column($run->history, 'opponent'), fn (string $o) => ! str_starts_with($o, 'Boss')));
    expect(count(array_unique($met)))->toBeGreaterThanOrEqual(4);
    foreach (range(1, count($run->history) - 1) as $i) {
        if (! str_starts_with($run->history[$i]['opponent'], 'Boss')) {
            expect($run->history[$i]['opponent'])->not->toBe($run->history[$i - 1]['opponent']);
        }
    }
});

it('shuffles the pairs anew every round and differently for every seed', function () {
    $rivals = array_map(fn (int $i) => ['id' => $i, 'out' => null], range(1, 7));
    $partner = fn (int $seed, int $round) => collect(Lobby::pairs($rivals, $seed, $round, true))->map(fn ($p) => $p[0] === 0 ? $p[1] : ($p[1] === 0 ? $p[0] : null))->filter()->first();
    expect(count(array_unique(array_map(fn ($r) => $partner(2, $r), range(1, 9)))))->toBeGreaterThanOrEqual(4)
        ->and(count(array_unique(array_map(fn ($s) => $partner($s, 1), range(100, 120)))))->toBeGreaterThanOrEqual(5)
        // last round's opponent is swapped out
        ->and(Lobby::pairs($rivals, 2, 1, true, avoid: $partner(2, 1)))->not->toContain([0, $partner(2, 1)], [$partner(2, 1), 0]);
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
    $run = withSavedRivals(5, array_fill_keys(range(101, 107), 2));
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

/** Every copy of every unit in the run: the pool, the player's shop, bench and board, each rival's, and the opponent's units that are borrowed. */
function copiesInPlay(RunEngine $run): int
{
    $state = $run->toArray();
    $count = function (array $s) {
        $n = count(array_filter($s['shop']));
        foreach ([...$s['bench'], ...array_values($s['board'])] as $held) {
            $n += $held === null ? 0 : Rules::copies($held['star']);
        }

        return $n;
    };
    $total = array_sum($state['pool']) + $count($state) + array_sum($state['opponent']['taken'] ?? []);
    foreach ($state['rivals'] as $r) {
        $total += isset($r['engine']) ? $count($r['engine']) : 0;
    }

    return $total;
}

it('gives every made-up rival a run of its own that shops and grows with the rounds', function () {
    $run = lobbyRun(5);
    $bots = collect($run->rivals)->where('kind', 'bot');
    expect($bots)->not->toBeEmpty()->and($bots->every(fn ($r) => isset($r['engine']) && $r['engine']['headless']))->toBeTrue();

    $bot = new RunBotDriver(UnitRegistry::default());
    while ($run->round < 6 && ! $run->isFinished()) {
        $bot->act($run);
    }
    $held = collect($run->rivals)->where('kind', 'bot')->where('out', null)->map(fn ($r) => count($r['engine']['board']) + count(array_filter($r['engine']['bench'])));

    expect($held->max())->toBeGreaterThan(2)->and(collect($run->rivals)->where('kind', 'bot')->where('out', null)->first()['engine']['round'])->toBe($run->round);
});

it('draws every player from one pool: no copy is made or lost as rivals buy, sell and fall', function () {
    $run = lobbyRun(9);
    $all = copiesInPlay($run);
    $bot = new RunBotDriver(UnitRegistry::default());
    for ($guard = 0; ! $run->isFinished() && $guard < 30; $guard++) {
        $bot->act($run);
        expect(copiesInPlay($run))->toBe($all);
    }
    // the pool really is shared: what the rivals hold is out of it
    expect(array_sum(UnitRegistry::default()->units() ? array_map(fn ($u) => Rules::POOL_COPIES[$u['tier']], UnitRegistry::default()->units()) : []))->toBe($all);
});

it('puts everything a fallen rival held back in the pool', function () {
    $run = lobbyRun(5);
    $bot = new RunBotDriver(UnitRegistry::default());
    for ($guard = 0; ! $run->isFinished() && $guard < 40 && collect($run->rivals)->where('out', '!==', null)->isEmpty(); $guard++) {
        $bot->act($run);
    }
    $fallen = collect($run->rivals)->first(fn ($r) => $r['out'] !== null && isset($r['engine']));
    if ($fallen !== null) {
        expect($fallen['engine']['status'])->toBe('out')->and($fallen['engine']['board'])->toBe([])->and(array_filter($fallen['engine']['bench']))->toBe([]);
    }
});

it('plays on the same from a saved run: the rivals are saved with it', function () {
    $a = lobbyRun(5);
    $b = lobbyRun(5);
    [$botA, $botB] = [new RunBotDriver(UnitRegistry::default()), new RunBotDriver(UnitRegistry::default())];
    for ($i = 0; $i < 4; $i++) {
        $botA->act($a);
        $botB->act($b);
        $b = RunEngine::fromArray($b->toArray());
    }

    expect($b->toArray())->toBe($a->toArray());
});

it('still plays a lobby run saved before rivals had runs of their own', function () {
    $run = lobbyRun(5);
    $state = $run->toArray();
    foreach ($state['rivals'] as $i => $r) {
        unset($state['rivals'][$i]['engine'], $state['rivals'][$i]['skill']);
    }
    $old = RunEngine::fromArray($state);
    $bot = new RunBotDriver(UnitRegistry::default());
    for ($guard = 0; ! $old->isFinished() && $guard < 40; $guard++) {
        $bot->act($old);
    }

    expect($old->isFinished())->toBeTrue()->and(collect($old->toArray()['rivals'])->every(fn ($r) => ! isset($r['engine'])))->toBeTrue();
});

it('fields different units on a made-up board, as a player does, instead of a row of one unit', function () {
    $registry = UnitRegistry::default();
    $boards = 0;
    $stacked = 0;
    foreach (range(1, 120) as $seed) {
        foreach ([1, 4, 8, 12, 16, 20] as $round) {
            $counts = array_count_values(array_column(BotBoard::build($seed, $round, $registry)['units'], 'unit'));
            $boards++;
            $stacked += max($counts) >= 3 ? 1 : 0;
            expect(max($counts))->toBeLessThanOrEqual(3, "seed {$seed} round {$round}");
        }
    }
    // three of one unit only where a late tier has too few units to fill the board
    expect($stacked / $boards)->toBeLessThan(0.06);
});

it('drops an item for the rival the player knocks out of the run, and gives rivals their own drops', function () {
    $state = lobbyRun()->toArray();
    $partner = $state['opponent']['rival'];
    expect($partner)->toBeInt();
    $state['board'] = ['0,1' => ['unit' => 'the-returned', 'star' => 3], '1,1' => ['unit' => 'swarm-queen', 'star' => 3]];
    $state['level'] = 2;
    $state['rivals'][$partner - 1]['hp'] = 1;
    $run = RunEngine::fromArray($state);
    $events = $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($run->rivals[$partner - 1]['out'])->toBe(1);
    $loot = collect($events)->firstWhere('type', 'loot');
    expect($loot)->not->toBeNull()->and($loot->data['from'])->toBe(Lobby::label($run->rivals[$partner - 1]))->and($run->stash)->toHaveCount(Rules::KNOCKOUT_DROPS);
});

it('sets the table by difficulty: what the rivals earn and how many play for merges, and keeps it when saved', function () {
    $table = fn (string $d) => RunEngine::start(5, null, LOBBY_PICKS, lobby: true, difficulty: $d);
    $easy = $table('easy');
    $hard = $table('hard');
    $merging = fn (RunEngine $run) => collect($run->rivals)->where('skill', 'stars')->count();
    expect($easy->difficulty)->toBe('easy')->and($merging($easy))->toBe(2)->and($merging($hard))->toBe(7)
        ->and($easy->rivals[0]['engine']['income_penalty'])->toBe(Rules::DIFFICULTIES['easy']['income_penalty'])
        ->and($hard->rivals[0]['engine']['income_penalty'])->toBe(Rules::DIFFICULTIES['hard']['income_penalty'])
        ->and(RunEngine::fromArray($hard->toArray())->difficulty)->toBe('hard')
        ->and(lobbyRun()->difficulty)->toBe(Rules::DEFAULT_DIFFICULTY);

    // a rival on a hard table ends the round with more gold than one on an easy table, everything else equal
    $gold = function (string $d) {
        $run = RunEngine::start(5, null, LOBBY_PICKS, lobby: true, difficulty: ['income_penalty' => Rules::DIFFICULTIES[$d]['income_penalty'], 'stars_pct' => 0]);
        $run->act(RunEngine::SEAT, ['type' => 'ready']);

        return array_sum(array_map(fn (array $r) => $r['engine']['gold'] + count(array_filter($r['engine']['bench'])) + count($r['engine']['board']), $run->rivals));
    };
    expect($gold('hard'))->toBeGreaterThan($gold('easy'));
    expect(fn () => RunEngine::start(5, null, LOBBY_PICKS, lobby: true, difficulty: 'brutal'))->toThrow(InvalidArgumentException::class);
});

it('still plays a run saved before there was a choice of table, with the old rival pay', function () {
    $state = lobbyRun()->toArray();
    unset($state['difficulty']);
    foreach ($state['rivals'] as $i => $r) {
        unset($state['rivals'][$i]['engine']['income_penalty'], $state['rivals'][$i]['engine']['difficulty']);
    }
    $run = RunEngine::fromArray($state);
    expect($run->difficulty)->toBeNull();
    $run->act(RunEngine::SEAT, ['type' => 'ready']);
    expect($run->round)->toBe(2)->and($run->rivals[0]['engine']['income_penalty'])->toBe(Rules::RIVAL_INCOME_PENALTY);
});
