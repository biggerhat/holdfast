<?php

namespace App\Game\Types;

use App\Game\Cards\CardRegistry;
use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Contracts\GameType;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Sim\Bot;
use App\Models\Game;
use App\Models\Seat;
use Random\Randomizer;

final class HoldfastType implements GameType
{
    public function __construct(private readonly CardRegistry $registry) {}

    public function key(): string
    {
        return Game::TYPE_HOLDFAST;
    }

    public function load(array $state): GameEngine
    {
        return GameMatch::fromArray($state, $this->registry);
    }

    public function bot(Seat $seat): BotDriver
    {
        return new HoldfastBot(new Bot(new Randomizer, $seat->bot_style ?? 'expand', $seat->bot_level ?? 'normal'));
    }

    public function standIn(): BotDriver
    {
        return new HoldfastBot(new Bot(new Randomizer, 'adaptive', 'easy'));
    }

    public function prepareAction(Game $game, GameEngine $engine, Seat $seat, array $action): array
    {
        if ($action['type'] !== 'skip_response') {
            return $action;
        }
        if (! $engine instanceof GameMatch || $engine->pending === null) {
            throw new RuleViolation('Nothing is waiting for a response.');
        }
        if ($engine->reactionResponder() !== $seat->number) {
            // anyone may close a window, but only once the responder's time is really up
            if ($game->pending_until === null || $game->pending_until->isFuture()) {
                throw new RuleViolation('They still have time to respond.');
            }

            return $action;
        }
        // the player being waited on pressing skip just answers: pass a window, give up a struggle
        $action['type'] = $engine->stage() === 'struggle' ? 'concede' : 'pass_reaction';

        return $action;
    }
}
