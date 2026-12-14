<?php

namespace App\Game\Types;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Contracts\GameType;
use App\Game\Engine\Event;
use App\Game\Gauntlet\Table\TableEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\Seat;

/** A Gauntlet table of several people, as a game the site can host. Its made-up players live inside the engine, not in seats. */
final class GauntletTableType implements GameType
{
    public function __construct(private readonly UnitRegistry $registry) {}

    public function key(): string
    {
        return Game::TYPE_TABLE;
    }

    public function load(array $state): GameEngine
    {
        return TableEngine::fromArray($state, $this->registry);
    }

    /** No seat is a bot (the made-up players are the engine's), so this only moves a stuck table on. */
    public function bot(Seat $seat): BotDriver
    {
        return $this->mover();
    }

    public function standIn(): BotDriver
    {
        return $this->mover();
    }

    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array
    {
        return $action;
    }

    private function mover(): BotDriver
    {
        return new class implements BotDriver
        {
            /** @var list<Event> */
            private array $events = [];

            public function act(GameEngine $engine): bool
            {
                return $this->step($engine);
            }

            public function step(GameEngine $engine): bool
            {
                $this->events = [...$this->events, ...$engine->forceAdvance()];

                return true;
            }

            public function takeEvents(): array
            {
                $events = $this->events;
                $this->events = [];

                return $events;
            }
        };
    }
}
