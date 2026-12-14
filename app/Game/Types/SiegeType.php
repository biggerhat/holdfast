<?php

namespace App\Game\Types;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Contracts\GameType;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Siege\SiegeBot;
use App\Game\Siege\SiegeEngine;
use App\Models\Game;
use App\Models\Seat;

/** Siege, the solo tower defence on the classic map, as a game the site can host. */
final class SiegeType implements GameType
{
    public function __construct(private readonly UnitRegistry $units) {}

    public function key(): string
    {
        return Game::TYPE_SIEGE;
    }

    public function load(array $state): GameEngine
    {
        return SiegeEngine::fromArray($state, $this->units);
    }

    public function bot(Seat $seat): BotDriver
    {
        return new SiegeBot;
    }

    public function standIn(): BotDriver
    {
        return new SiegeBot;
    }

    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array
    {
        return $action;
    }
}
