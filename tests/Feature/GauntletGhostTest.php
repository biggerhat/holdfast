<?php

use App\Game\Engine\Event;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\GauntletGhost;
use App\Models\GauntletResult;
use App\Models\User;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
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

it('seats no saved run at the table, but still gives a saved run\'s board for each round, mirrored (runs saved with them)', function () {
    $ghost = ghostRow();
    GauntletGhost::query()->whereKey($ghost->id)->update(['round' => 2]);
    [$game] = app(GameService::class)->startRun('Bo', null, 9, TEAM);

    $rivals = collect($game->fresh()->state['rivals']);
    expect($rivals)->toHaveCount(7)->and($rivals->pluck('kind')->unique()->all())->toBe(['bot']);

    $board = app(GhostBook::class)->rival($ghost->game_id, 2);
    expect($board['ghost'])->toBe($ghost->id)->and($board['label'])->toBe('Ada (Juggernaut)')
        ->and(array_column($board['units'], 'hex'))->toBe(['0,-1', '-1,-2'])->and($board['walls'])->toBe(['0,-1|0,-2']);
    // it never got to round 3
    expect(app(GhostBook::class)->rival($ghost->game_id, 3))->toBeNull();
});

it('never seats a run as a rival of itself', function () {
    ghostRow(['seed' => 9]);
    [$game] = app(GameService::class)->startRun('Bo', null, 9, TEAM);

    expect(collect($game->fresh()->state['rivals'])->where('kind', 'ghost')->all())->toBe([]);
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
    $state['offer'] = null;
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

it('plays a run with saved runs about without losing a copy of any unit', function () {
    foreach (range(1, 8) as $i) {
        playedRound(300 + $i);
    }
    $registry = UnitRegistry::default();
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, 77, TEAM);
    $engine = app(GameService::class)->engine($game);
    (new RunBotDriver($registry))->act($engine);

    $state = $engine->toArray();
    $held = function (array $s) {
        $n = count(array_filter($s['shop']));
        foreach ([...$s['bench'], ...array_values($s['board'])] as $u) {
            $n += $u === null ? 0 : Rules::copies($u['star']);
        }

        return $n;
    };
    // the rivals shop from the same pool, so what they hold counts too
    $copies = array_sum($state['pool']) + $held($state) + array_sum($state['opponent']['taken'] ?? []);
    foreach ($state['rivals'] as $r) {
        $copies += isset($r['engine']) ? $held($r['engine']) : 0;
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
    expect(app(GhostBook::class)->record(Game::query()->find($ghost->game_id)))->toBe([['round' => 2, 'fights' => 2, 'wins' => 1, 'watch' => true]])
        ->and($beaten->state['history'])->toHaveCount(1);
});

it('rates a player by the rounds their latest runs reached, in tenths', function () {
    $user = User::factory()->create();
    expect(GauntletResult::rating($user->id))->toBeNull()->and(GauntletResult::rating(null))->toBeNull();
    foreach ([10, 14] as $rounds) {
        $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::FINISHED, 'max_players' => 1, 'game_type' => Game::TYPE_GAUNTLET]);
        GauntletResult::create(['game_id' => $game->id, 'user_id' => $user->id, 'name' => 'Ada', 'rounds' => $rounds, 'won' => false, 'hp' => 0]);
    }

    expect(GauntletResult::rating($user->id))->toBe(120);
});

it('gives a run a board of a player like it before one closer in power', function () {
    $like = collect([150, 155, 160])->map(fn (int $rating) => ghostRow(['power' => 30, 'rating' => $rating])->id)->all();
    ghostRow(['power' => 6, 'rating' => 40]);
    ghostRow(['power' => 6, 'rating' => 300]);
    $book = app(GhostBook::class);

    // the three boards of players nearest in rating are the choice, whatever their power
    $chosen = collect(range(1, 24))->map(fn ($seed) => $book->ghost(1, 6, $seed, 150)['ghost'])->unique();
    expect($chosen->diff($like)->all())->toBe([])->and($chosen->count())->toBeGreaterThan(1);
    // with no rating to match, power decides as before: the boards close in power are in the choice too
    expect(collect(range(1, 24))->map(fn ($seed) => $book->ghost(1, 6, $seed, null)['ghost'])->unique()->diff($like)->isNotEmpty())->toBeTrue();
});

it('keeps the latest fight against a board for its owner to watch, and nobody else\'s', function () {
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, 7, TEAM);
    $mine = GauntletGhost::create(['game_id' => $game->id, 'seed' => 7, 'name' => 'Bo', 'round' => 1, 'power' => 3, 'units' => [['unit' => 'husk', 'hex' => '0,1', 'star' => 1]], 'walls' => [], 'picks' => TEAM]);
    $other = ghostRow(['round' => 1]);
    $book = app(GhostBook::class);
    expect($book->fightOf($game, 1))->toBeNull();

    [$challenger] = app(GameService::class)->startRun('Cy', null, 8, TEAM);
    $fight = new Event('fight', ['round' => 1, 'opponent' => 'Bo', 'ghost' => $mine->id, 'winner' => 'b', 'damage' => 2, 'hp' => 38, 'walls' => ['0,1|0,2'], 'setup' => [['id' => 1, 'side' => 'a', 'unit' => 'husk', 'star' => 1]], 'events' => [['t' => 0, 'type' => 'end', 'winner' => 'b']]]);
    $book->observe($challenger, [$fight]);

    $seen = $book->fightOf($game, 1);
    expect($seen['challenger'])->toBe('A guest')->and($seen['winner'])->toBe('b')->and($seen['events'])->toHaveCount(1)
        ->and($book->record($game)[0])->toMatchArray(['round' => 1, 'fights' => 1, 'wins' => 1, 'watch' => true])
        ->and($book->fightOf($game, 2))->toBeNull()
        ->and($book->fightOf(Game::query()->findOrFail($other->game_id), 1))->toBeNull();
});

it('hands a fight to the run page only when asked for, and only for its own run', function () {
    [$game, $seat] = app(GameService::class)->startRun('Bo', null, 7, TEAM);
    $mine = GauntletGhost::create(['game_id' => $game->id, 'seed' => 7, 'name' => 'Bo', 'round' => 1, 'power' => 3, 'units' => [['unit' => 'husk', 'hex' => '0,1', 'star' => 1]], 'walls' => [], 'picks' => TEAM]);
    [$challenger] = app(GameService::class)->startRun('Cy', null, 8, TEAM);
    app(GhostBook::class)->observe($challenger, [new Event('fight', ['round' => 1, 'opponent' => 'Bo', 'ghost' => $mine->id, 'winner' => 'a', 'damage' => 0, 'hp' => 40, 'walls' => [], 'setup' => [], 'events' => [['t' => 0, 'type' => 'end', 'winner' => 'a']]])]);
    $this->get(route('gauntlet.runs.show', [$game, 'ghost_round' => 1]))->assertForbidden();
    $holding = fn () => $this->withCookie(SeatResolver::cookieName($game), $seat->token);

    $first = $holding()->get(route('gauntlet.runs.show', $game))->assertOk()->assertInertia(fn (Assert $page) => $page->where('ghostRecord.0.watch', true)->missing('ghostFight'));
    $holding()->get(route('gauntlet.runs.show', [$game, 'ghost_round' => 1]), ['X-Inertia' => 'true', 'X-Inertia-Version' => $first->viewData('page')['version'], 'X-Inertia-Partial-Component' => 'Gauntlet/Run', 'X-Inertia-Partial-Data' => 'ghostFight'])
        ->assertOk()->assertJsonPath('props.ghostFight.challenger', 'A guest')->assertJsonPath('props.ghostFight.winner', 'a');
});
