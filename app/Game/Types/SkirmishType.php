<?php

namespace App\Game\Types;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Contracts\GameType;
use App\Game\Skirmish\SkirmishBot;
use App\Game\Skirmish\SkirmishEngine;
use App\Models\Game;
use App\Models\Seat;

/** Skirmish, three Champions a side with no cards, as a game the site can host. */
final class SkirmishType implements GameType
{
    public function key(): string
    {
        return Game::TYPE_SKIRMISH;
    }

    public function load(array $state): GameEngine
    {
        return SkirmishEngine::fromArray($state);
    }

    public function bot(Seat $seat): BotDriver
    {
        return new SkirmishBot($seat->bot_level ?? 'normal');
    }

    public function standIn(): BotDriver
    {
        return new SkirmishBot('easy');
    }

    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array
    {
        return $action;
    }
}
