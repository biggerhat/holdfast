<?php

namespace App\Game\Types;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\GameMatch;
use App\Game\Sim\Bot;
use InvalidArgumentException;

/** Holdfast's {@see Bot} behind the generic computer-player contract. */
final class HoldfastBot implements BotDriver
{
    public function __construct(private readonly Bot $bot) {}

    public function act(GameEngine $engine): bool
    {
        return $this->bot->act($this->match($engine));
    }

    public function step(GameEngine $engine): bool
    {
        return $this->bot->step($this->match($engine));
    }

    public function takeEvents(): array
    {
        $events = $this->bot->events;
        $this->bot->events = [];

        return $events;
    }

    private function match(GameEngine $engine): GameMatch
    {
        return $engine instanceof GameMatch ? $engine : throw new InvalidArgumentException('The Holdfast bot only plays Holdfast.');
    }
}
