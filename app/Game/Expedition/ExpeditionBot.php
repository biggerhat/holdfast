<?php

namespace App\Game\Expedition;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Skirmish\SkirmishBot;
use App\Game\Skirmish\SkirmishEngine;

/**
 * Plays an Expedition step by step, for tuning (`holdfast:expedition`) and to play on when a clock runs out: fights
 * as the Skirmish bot does, rests when hurt, takes recruits until the party is full and then relics, and avoids elites
 * when the party is low.
 */
final class ExpeditionBot implements BotDriver
{
    /** @var list<Event> */
    private array $events = [];

    public function act(GameEngine $engine): bool
    {
        return $this->step($engine);
    }

    public function step(GameEngine $engine): bool
    {
        if (! $engine instanceof ExpeditionEngine || $engine->isFinished()) {
            return false;
        }
        try {
            array_push($this->events, ...$engine->act(1, $this->choice($engine)));
        } catch (RuleViolation) {
            array_push($this->events, ...$engine->forceAdvance());
        }

        return true;
    }

    public function takeEvents(): array
    {
        [$out, $this->events] = [$this->events, []];

        return $out;
    }

    /** @return array<string, mixed> */
    private function choice(ExpeditionEngine $e): array
    {
        $health = array_sum(array_column($e->party, 'hp')) / max(1, array_sum(array_column($e->party, 'max')));
        switch ($e->phase) {
            case 'fight':
                $f = SkirmishEngine::fromArray((array) $e->fight);
                $plan = (new SkirmishBot)->planFor($f, 1);

                return $plan[0] ?? ['type' => 'end_turn'];
            case 'reward':
                foreach ($e->offer as $i => $o) {
                    if ($o['type'] === 'recruit' && count($e->party) < $e->partyMax()) {
                        return ['type' => 'pick', 'index' => $i];
                    }
                }
                foreach ($e->offer as $i => $o) {
                    if ($o['type'] === ($health < 0.5 ? 'heal' : 'relic')) {
                        return ['type' => 'pick', 'index' => $i];
                    }
                }

                return ['type' => 'pick', 'index' => 0];
            case 'shop':
                foreach ($e->offer as $i => $o) {
                    if ($o['price'] <= $e->gold && (($o['type'] === 'recruit' && count($e->party) < $e->partyMax()) || $o['type'] === 'relic' || ($o['type'] === 'heal' && $health < 0.6))) {
                        return ['type' => 'buy', 'index' => $i];
                    }
                }

                return ['type' => 'leave'];
            case 'rest':
                return ['type' => 'rest'];
            case 'event':
                return ['type' => 'choose', 'index' => count($e->eventDef()['options']) - 1];
            default:
                $next = $e->next();
                $kinds = fn (int $n) => $e->map['nodes'][$n]['kind'];
                usort($next, fn (int $a, int $b) => $this->want($e, $kinds($b), $health) <=> $this->want($e, $kinds($a), $health));

                return ['type' => 'go', 'node' => $next[0]];
        }
    }

    private function want(ExpeditionEngine $e, string $kind, float $health): int
    {
        return match ($kind) {
            'rest' => $health < 0.6 ? 5 : 1,
            'shop' => 3,
            'elite' => $health > 0.9 && count($e->party) >= 3 ? 3 : 0,
            'event' => 2,
            default => 3,
        };
    }
}
