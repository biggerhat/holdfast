<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use InvalidArgumentException;

/** {@see RunBot} behind the generic computer-player contract. One `act` plays out a whole round. */
final class RunBotDriver implements BotDriver
{
    private const MAX_ACTIONS = 80;

    /** @var list<Event> */
    private array $events = [];

    private readonly RunBot $bot;

    public function __construct(UnitRegistry $registry, string $skill = 'basic')
    {
        $this->bot = new RunBot($registry, skill: $skill);
    }

    public function act(GameEngine $engine): bool
    {
        $run = $this->run($engine);
        $round = $run->round;
        for ($i = 0; $i < self::MAX_ACTIONS && ! $run->isFinished() && $run->round === $round; $i++) {
            if (! $this->do($run)) {
                return false;
            }
        }

        return true;
    }

    public function step(GameEngine $engine): bool
    {
        return $this->do($this->run($engine));
    }

    public function takeEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    private function do(RunEngine $run): bool
    {
        $action = $this->bot->nextAction($run);
        try {
            array_push($this->events, ...$run->act(RunEngine::SEAT, $action));
        } catch (RuleViolation) {
            // the bot misjudged: fight with what it has rather than get stuck
            array_push($this->events, ...$run->forceAdvance());
        }

        return true;
    }

    private function run(GameEngine $engine): RunEngine
    {
        return $engine instanceof RunEngine ? $engine : throw new InvalidArgumentException('The run bot only plays runs.');
    }
}
