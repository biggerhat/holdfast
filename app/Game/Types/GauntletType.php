<?php

namespace App\Game\Types;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Contracts\GameType;
use App\Game\Gauntlet\Run\OpponentSource;
use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\Seat;

/** The solo auto-battler run, as a game the site can host. */
final class GauntletType implements GameType
{
    public function __construct(private readonly UnitRegistry $registry, private readonly ?OpponentSource $source = null) {}

    public function key(): string
    {
        return Game::TYPE_GAUNTLET;
    }

    public function load(array $state): GameEngine
    {
        return RunEngine::fromArray($state, $this->registry, $this->source);
    }

    public function bot(Seat $seat): BotDriver
    {
        return new RunBotDriver($this->registry);
    }

    public function standIn(): BotDriver
    {
        return new RunBotDriver($this->registry);
    }

    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array
    {
        return $action;
    }
}
