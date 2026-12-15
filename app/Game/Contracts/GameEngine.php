<?php

namespace App\Game\Contracts;

use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;

/**
 * What the server needs from a game, and nothing more. The game services, the async clock, the bot runner and the
 * simulators talk to this, never to a particular game's rules, so a second game only has to implement it.
 *
 * An engine is the authoritative state of one match. It validates every action, changes only when the action is legal
 * and reports what happened as {@see Event}s. Randomness must come from a seeded source stored in the state, so a saved
 * match plays on identically.
 */
interface GameEngine
{
    /** The seat whose input the game is waiting on right now (the active player, or whoever must answer an open window). */
    public function awaitedSeat(): int;

    /** Whether the game is waiting on an answer to something already played (a response window), rather than on a turn. */
    public function isAnswering(): bool;

    public function isFinished(): bool;

    /**
     * Which turn of play this is, counting up, for a game where the same seat is awaited turn after turn (a solo run),
     * so a slow-paced game can tell that a new turn began and start a new clock. A game whose awaited seat changes
     * between turns may simply return 0.
     */
    public function turnNumber(): int;

    /** The winning seat once the match is finished (null while it is not, or for a draw). */
    public function winnerSeat(): ?int;

    /**
     * Apply one action from a seat. The action is a plain array with a 'type' key, already shape-checked by the caller.
     *
     * @param  array<string, mixed>  $action
     * @return list<Event>
     *
     * @throws RuleViolation when the rules forbid it; nothing has changed
     */
    public function act(int $seat, array $action): array;

    /**
     * The least harmful way to move the game on when whoever it is waiting on cannot or will not act: a bot that is
     * stuck, a clock that ran out. It must always make progress.
     *
     * @return list<Event>
     */
    public function forceAdvance(): array;

    /**
     * A player gives the game up, at any time and whoever's turn it is: their part ends and the others play on (or the game does).
     *
     * @return list<Event>
     */
    public function quit(int $seat): array;

    /** The whole state as plain data, to be stored. The game's own `fromArray` reads it back. */
    public function toArray(): array;
}
