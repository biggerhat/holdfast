<?php

namespace App\Game\Types;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Contracts\GameType;
use App\Game\Expedition\ExpeditionBot;
use App\Game\Expedition\ExpeditionEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\Seat;

/** Expedition, a solo run with one Champion and its recruits, as a game the site can host. */
final class ExpeditionType implements GameType
{
    public function __construct(private readonly UnitRegistry $units) {}

    public function key(): string
    {
        return Game::TYPE_EXPEDITION;
    }

    public function load(array $state): GameEngine
    {
        return ExpeditionEngine::fromArray($state, $this->units);
    }

    public function bot(Seat $seat): BotDriver
    {
        return new ExpeditionBot;
    }

    public function standIn(): BotDriver
    {
        return new ExpeditionBot;
    }

    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array
    {
        return $action;
    }
}
