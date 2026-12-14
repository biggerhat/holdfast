<?php

namespace App\Http\Controllers\Games;

use App\Game\Cards\CardRegistry;
use App\Game\Puzzles\Puzzle;
use App\Game\Puzzles\PuzzleBook;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Holdfast puzzles: the list (with the day's puzzle, and which you have solved) and starting one. */
class PuzzleController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats, private readonly CardRegistry $registry) {}

    public function index(Request $request): Response
    {
        $book = PuzzleBook::default();
        $solved = $request->user() === null ? [] : Game::solvedPuzzles($request->user()->id);
        $names = collect($this->registry->componentSummaries('champions'))->pluck('name', 'id');

        return Inertia::render('Holdfast/Puzzles', [
            'puzzles' => array_map(fn (Puzzle $p) => [
                'id' => $p->id(), 'title' => $p->def['title'], 'difficulty' => (int) $p->def['difficulty'], 'text' => $p->def['text'], 'goal' => $p->goalText(),
                'you' => $p->def['you']['champion'], 'you_name' => $names[$p->def['you']['champion']] ?? '', 'them_name' => $names[$p->def['them']['champion']] ?? '',
                'solved' => in_array($p->id(), $solved, true),
            ], $book->all()),
            'daily' => $book->daily(now('UTC')->toDateString())->id(),
            'signed_in' => $request->user() !== null,
        ]);
    }

    public function start(Request $request, string $puzzle): RedirectResponse
    {
        $p = PuzzleBook::default()->find($puzzle) ?? abort(404);
        [$game, $seat] = $this->games->startPuzzle($p, $request->user()->name ?? 'You', $request->user());
        $this->seats->remember($game, $seat);

        return redirect()->route('games.show', $game);
    }
}
