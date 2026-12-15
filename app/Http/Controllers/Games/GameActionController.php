<?php

namespace App\Http\Controllers\Games;

use App\Game\Engine\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Games\GameActionRequest;
use App\Models\Game;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GameActionController extends Controller
{
    public function __construct(private readonly GameService $games, private readonly SeatResolver $seats) {}

    public function store(GameActionRequest $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null, 403);

        try {
            $this->games->act($game, $seat, $request->validated());
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }

    /** Give the game up: the one door for every kind of game, then back to where that game starts. */
    public function quit(Request $request, Game $game): RedirectResponse
    {
        $seat = $this->seats->resolve($request, $game);
        abort_if($seat === null, 403);

        try {
            $this->games->quit($game, $seat);
        } catch (RuleViolation $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        return back();
    }
}
