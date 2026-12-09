<?php

namespace App\Game\Contracts;

use App\Game\Engine\RuleViolation;
use App\Models\Game;
use App\Models\Seat;

/**
 * One kind of game the site can host (`games.game_type`). It tells the generic services how to load a saved match,
 * how its computer players play, and how to read an action that needs the surrounding game row to make sense of.
 */
interface GameType
{
    /** The value stored in `games.game_type`. */
    public function key(): string;

    /** Rebuild the engine from a saved state ({@see GameEngine::toArray()}). */
    public function load(array $state): GameEngine;

    /** The computer player for a bot seat. */
    public function bot(Seat $seat): BotDriver;

    /** The easy computer player that takes over for someone whose clock ran out. */
    public function standIn(): BotDriver;

    /**
     * Turn what the client sent into the action the engine should get, or refuse it. For actions whose meaning
     * depends on the game row (for example a clock) rather than on the engine alone. Most games return it unchanged.
     *
     * @param  array<string, mixed>  $action
     * @return array<string, mixed>
     *
     * @throws RuleViolation
     */
    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array;
}
