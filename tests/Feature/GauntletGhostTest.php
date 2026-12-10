<?php

use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\GauntletGhost;
use App\Models\GauntletResult;
use App\Services\Game\GameService;
use App\Services\Gauntlet\GhostBook;
use Inertia\Testing\AssertableInertia as Assert;

const TEAM = ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'helix-dynamics'];

function ghostRow(array $with = []): GauntletGhost
{
    $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::FINISHED, 'max_players' => 1, 'game_type' => Game::TYPE_GAUNTLET]);

    return GauntletGhost::create([...[
        'game_id' => $game->id, 'seed' => random_int(1, 1_000_000), 'name' => 'Ada', 'round' => 1, 'power' => 2,
        'units' => [['unit' => 'ram-frame', 'hex' => '0,1', 'star' => 1], ['unit' => 'scout-rifle', 'hex' => '1,2', 'star' => 1]], 'walls' => ['0,1|0,2'], 'picks' => TEAM,
    ], ...$with]);
}

/** A run played one round, as the service does it. */
function playedRound(int $seed = 7): array
{
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, $seed, TEAM);
    $state = $game->state;
    $state['board'] = ['0,1' => ['unit' => 'ram-frame', 'star' => 1]];
    $game->update(['state' => $state]);
    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    return [$game->fresh(), $seat];
}

it('mirrors a ghost to the other side of the arena', function () {
    expect(GhostBook::mirror('2,1'))->toBe('-2,-1')->and(GhostBook::mirror('0,3'))->toBe('0,-3')->and(GhostBook::mirror('0,0'))->toBe('0,0')
        ->and(GhostBook::mirrorEdge('0,1|0,2'))->toBe('0,-1|0,-2');
});

it('saves the board a run fought with, without putting it in the game log', function () {
    [$game] = playedRound();

    $ghost = GauntletGhost::query()->where('game_id', $game->id)->sole();
    expect($ghost->round)->toBe(1)->and($ghost->power)->toBe(1)->and($ghost->units)->toBe([['unit' => 'ram-frame', 'hex' => '0,1', 'star' => 1]])->and($ghost->picks)->toBe(TEAM)->and($ghost->name)->toBe('A guest');
    expect($game->events()->pluck('type')->all())->toContain('fight')->not->toContain('snapshot');
});

it('does not save an empty board', function () {
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, 3, TEAM);
    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    expect(GauntletGhost::query()->count())->toBe(0);
});

it('has a run face the saved board of another run for the round, mirrored', function () {
    $ghost = ghostRow();
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, 9, TEAM);
    // the next round starts when this one is fought; ghosts are asked for it then
    $state = $game->state;
    $state['board'] = ['0,1' => ['unit' => 'ram-frame', 'star' => 1]];
    $game->update(['state' => $state]);
    GauntletGhost::query()->whereKey($ghost->id)->update(['round' => 2]);

    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    $opponent = $game->fresh()->state['opponent'];
    expect($opponent['ghost'])->toBe($ghost->id)->and($opponent['label'])->toBe('Ada (Juggernaut)')
        ->and(array_column($opponent['units'], 'hex'))->toBe(['0,-1', '-1,-2'])->and($opponent['walls'])->toBe(['0,-1|0,-2']);
});

it('never gives a run its own board, and falls back to a made-up one with nothing saved', function () {
    $own = ghostRow(['seed' => 55, 'round' => 1]);
    $book = app(GhostBook::class);

    expect($book->ghost(1, 2, 55))->toBeNull()->and($book->ghost(1, 2, 56)['ghost'])->toBe($own->id)->and($book->ghost(2, 2, 56))->toBeNull();
    $run = RunEngine::start(55, null, null, $book);
    expect($run->opponent['label'])->not->toBe('Ada (Juggernaut)')->and($run->opponent)->not->toHaveKey('ghost');
});

it('picks among the closest in power, and the same run always gets the same one', function () {
    $near = ghostRow(['power' => 6]);
    ghostRow(['power' => 5]);
    ghostRow(['power' => 7]);
    foreach ([40, 41, 42] as $far) {
        ghostRow(['power' => $far]);
    }
    $book = app(GhostBook::class);

    $chosen = collect(range(1, 40))->map(fn ($seed) => $book->ghost(1, 6, $seed)['ghost'])->unique();

    expect($chosen->count())->toBeGreaterThan(1)->and($chosen->count())->toBeLessThanOrEqual(3)->and($chosen)->toContain($near->id);
    expect($book->ghost(1, 6, 5))->toBe($book->ghost(1, 6, 5));
});

it('skips a ghost holding a unit the game no longer has', function () {
    $stale = ghostRow(['units' => [['unit' => 'removed-unit', 'hex' => '0,1', 'star' => 1]], 'power' => 6]);
    $fine = ghostRow(['power' => 20]);

    expect(app(GhostBook::class)->ghost(1, 6, 1)['ghost'])->toBe($fine->id)->and($stale->id)->not->toBe($fine->id);
});

it('keeps only the newest boards of a round', function () {
    foreach (range(1, GhostBook::KEEP_PER_ROUND + 5) as $i) {
        [$game] = playedRound(100 + $i);
    }

    expect(GauntletGhost::query()->where('round', 1)->count())->toBe(GhostBook::KEEP_PER_ROUND);
    expect(GauntletGhost::query()->where('game_id', $game->id)->exists())->toBeTrue();
});

it('records how a run ended and ranks the best first', function () {
    [$game, $seat] = playedRound(21);
    $state = $game->state;
    $state['hp'] = 1;
    $state['board'] = [];
    $game->update(['state' => $state]);
    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    $result = GauntletResult::query()->where('game_id', $game->id)->sole();
    expect($result->won)->toBeFalse()->and($result->rounds)->toBe(2)->and($result->hp)->toBe(0)->and($result->picks)->toBe(TEAM);

    GauntletResult::create(['game_id' => ghostRow()->game_id, 'name' => 'Champion', 'rounds' => 30, 'won' => true, 'hp' => 12, 'picks' => TEAM]);
    GauntletResult::create(['game_id' => ghostRow()->game_id, 'name' => 'Close', 'rounds' => 29, 'won' => false, 'hp' => 0, 'picks' => TEAM]);

    $this->get(route('gauntlet.leaderboard'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Gauntlet/Leaderboard')->has('rows', 3)
        ->where('rows.0.name', 'Champion')->where('rows.1.name', 'Close')->where('rows.0.commander', 'Juggernaut'));
});

it('shows an empty leaderboard before any run is done', function () {
    $this->get(route('gauntlet.leaderboard'))->assertInertia(fn (Assert $p) => $p->has('rows', 0));
});

it('plays a whole run against ghosts without losing a copy of any unit', function () {
    foreach (range(1, 8) as $i) {
        playedRound(300 + $i);
    }
    $registry = UnitRegistry::default();
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, 77, TEAM);
    $engine = app(GameService::class)->engine($game);
    (new RunBotDriver($registry))->act($engine);

    $state = $engine->toArray();
    $copies = array_sum($state['pool']) + count(array_filter($state['shop'])) + array_sum($state['opponent']['taken']);
    foreach ([...$state['bench'], ...array_values($state['board'])] as $held) {
        $copies += $held === null ? 0 : Rules::copies($held['star']);
    }

    expect($copies)->toBe(array_sum(array_map(fn ($u) => Rules::POOL_COPIES[$u['tier']], $registry->units())));
});

it('counts how a board did against the runs that met it', function () {
    $ghost = ghostRow(['round' => 2]);
    $meet = function (int $seed, string $verdict) use ($ghost) {
        [$game, $seat] = app(GameService::class)->startRun('Bo', null, $seed, TEAM);
        $state = $game->state;
        $state['round'] = 2;
        $state['board'] = ['0,1' => ['unit' => 'ram-frame', 'star' => 1]];
        $state['opponent'] = [...$state['opponent'], 'ghost' => $ghost->id, 'label' => 'Ada'];
        // the run meets the ghost board as its opponent
        $state['opponent']['units'] = $verdict === 'lose'
            ? [['unit' => 'ram-frame', 'hex' => '0,-1', 'star' => 3]]
            : [['unit' => 'husk', 'hex' => '0,-1', 'star' => 1]];
        $game->update(['state' => $state]);
        app(GameService::class)->act($game, $seat, ['type' => 'ready']);

        return $game->fresh();
    };

    $beaten = $meet(1, 'lose');
    $meet(2, 'win');

    $ghost->refresh();
    expect($ghost->fights)->toBe(2)->and($ghost->wins)->toBe(1);
    expect(app(GhostBook::class)->record(Game::query()->find($ghost->game_id)))->toBe([['round' => 2, 'fights' => 2, 'wins' => 1]])
        ->and($beaten->state['history'])->toHaveCount(1);
});
