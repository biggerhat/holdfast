<?php

use App\Game\Cards\CardRegistry;
use App\Game\Puzzles\Puzzle;
use App\Game\Puzzles\PuzzleBook;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** @return list<string> read straight from the file: datasets are built before the app boots */
function puzzleIds(): array
{
    return array_column(json_decode((string) file_get_contents(__DIR__.'/../../resources/game/puzzles.json'), true), 'id');
}

/** @param  list<array<string, mixed>>  $actions */
function playPuzzle(Puzzle $p, array $actions): string
{
    $m = $p->build(CardRegistry::default());
    foreach ($actions as $a) {
        $m->act(Puzzle::YOU, Puzzle::resolve($m, $a));
        Puzzle::settle($m);
    }

    return $p->status($m);
}

function guestSeat(Seat $seat): TestCase
{
    return test()->withCookie(SeatResolver::cookieName($seat->game), $seat->token);
}

it('has puzzles that are well formed: known Champions, packs and cards, a goal and a recorded solution', function () {
    $registry = CardRegistry::default();
    $ids = [];
    foreach (PuzzleBook::default()->all() as $p) {
        $ids[] = $p->id();
        foreach (['you', 'them'] as $side) {
            expect($registry->componentIds('champions'))->toContain($p->def[$side]['champion'])
                ->and($registry->componentIds('coaches'))->toContain($p->def[$side]['coach'])
                ->and($registry->componentIds('sponsors'))->toContain($p->def[$side]['sponsor']);
            foreach ($p->def[$side]['hand'] ?? [] as $card) {
                expect(fn () => $registry->card($card))->not->toThrow(Throwable::class);
            }
        }
        expect($p->def['goal']['kind'])->toBeIn(['defeat', 'tiles'])
            ->and($p->def['solution'])->not->toBeEmpty()
            ->and($p->def['hint'])->not->toBeEmpty()
            ->and($p->def['difficulty'])->toBeIn([1, 2, 3]);
    }
    expect($ids)->toBe(array_values(array_unique($ids)));
});

it('solves every puzzle with its recorded solution', function (string $id) {
    $p = PuzzleBook::default()->find($id);
    expect(playPuzzle($p, $p->def['solution']))->toBe('solved');
})->with(puzzleIds());

it('fails every puzzle when the turn ends at once, and none is solved before you act', function (string $id) {
    $p = PuzzleBook::default()->find($id);
    expect(playPuzzle($p, []))->toBe('playing')
        ->and(playPuzzle($p, [['type' => 'end_turn']]))->toBe('failed');
})->with(puzzleIds());

it('lists the puzzles with the day\'s pick and what a player has solved', function () {
    $this->get(route('puzzles.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Holdfast/Puzzles')
        ->has('puzzles', count(PuzzleBook::default()->all()))
        ->where('puzzles.0.solved', false)
        ->where('signed_in', false)
        ->where('daily', PuzzleBook::default()->daily(now('UTC')->toDateString())->id()));
});

it('plays a puzzle through the site: solved, marked solved, kept out of ratings and the dashboard', function () {
    $user = User::factory()->create();
    $p = PuzzleBook::default()->all()[0];
    $this->actingAs($user)->post(route('puzzles.start', $p->id()))->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    expect($game->puzzle)->toBe($p->id())->and($game->practice)->toBeTrue()->and($game->status)->toBe(Game::ACTIVE);
    $seat = $game->seats()->where('number', 1)->firstOrFail();
    expect($seat->user_id)->toBe($user->id)->and($seat->champion)->toBe($p->def['you']['champion']);

    $this->actingAs($user)->get(route('games.show', $game))->assertInertia(fn (Assert $page) => $page
        ->where('game.puzzle.id', $p->id())->where('game.puzzle.solved', null));

    foreach ($p->def['solution'] as $a) {
        $m = app(GameService::class)->match($game->fresh());
        $this->actingAs($user)->post(route('games.actions', $game), Puzzle::resolve($m, $a))->assertSessionHasNoErrors();
    }
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBe(1)
        ->and($game->events()->where('type', 'puzzle')->first()->data)->toBe(['puzzle' => $p->id(), 'solved' => true]);

    $this->actingAs($user)->get(route('games.show', $game))->assertInertia(fn (Assert $page) => $page
        ->where('game.puzzle.solved', true)->where('game.puzzle.next', PuzzleBook::default()->all()[1]->id()));
    $this->actingAs($user)->get(route('puzzles.index'))->assertInertia(fn (Assert $page) => $page
        ->where('puzzles.0.solved', true)->where('puzzles.1.solved', false)->where('signed_in', true));
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('matches', 0));
});

it('ends a puzzle as failed when the turn is ended, and a guest can start one', function () {
    $p = PuzzleBook::default()->all()[0];
    $this->post(route('puzzles.start', $p->id()))->assertRedirect();
    $game = Game::query()->latest('id')->firstOrFail();
    $seat = $game->seats()->where('number', 1)->firstOrFail();
    expect($seat->user_id)->toBeNull();

    guestSeat($seat)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBe(2)
        ->and($game->events()->where('type', 'puzzle')->first()->data['solved'])->toBeFalse();
    guestSeat($seat)->post(route('games.actions', $game), ['type' => 'end_turn'])->assertSessionHasErrors();
});

it('refuses a puzzle that does not exist', function () {
    $this->post(route('puzzles.start', 'no-such-puzzle'))->assertNotFound();
});

it('picks a puzzle for every day, and the same one all day', function () {
    $book = PuzzleBook::default();
    expect($book->daily('2026-12-14')->id())->toBe($book->daily('2026-12-14')->id());
    $seen = [];
    for ($d = 0; $d < count($book->all()); $d++) {
        $seen[$book->daily(date('Y-m-d', strtotime("2026-01-01 +{$d} days")))->id()] = true;
    }
    expect($seen)->toHaveCount(count($book->all()));
});
