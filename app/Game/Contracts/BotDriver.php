<?php

namespace App\Game\Contracts;

use App\Game\Engine\Event;

/** A computer player for one seat. It plays on whatever engine it is handed and keeps the events it caused. */
interface BotDriver
{
    /** Play until the game waits on someone else. Returns false when it could do nothing (a stuck game). */
    public function act(GameEngine $engine): bool;

    /** Make exactly one move, so a server can pace the bot. Returns false when it could do nothing. */
    public function step(GameEngine $engine): bool;

    /** The events the bot has caused since the last call; the list is emptied. @return list<Event> */
    public function takeEvents(): array;
}
