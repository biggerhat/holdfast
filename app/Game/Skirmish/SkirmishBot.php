<?php

namespace App\Game\Skirmish;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

/**
 * A Skirmish player that looks one turn ahead: every Champion it may use, every tile it can reach (or staying put),
 * every attack and ability from there, scored by the damage done, the falls caused, and how exposed it is left.
 * 'easy' takes the third-best plan now and then.
 */
final class SkirmishBot implements BotDriver
{
    /** @var list<Event> */
    private array $events = [];

    public function __construct(public readonly string $level = 'normal') {}

    public function act(GameEngine $engine): bool
    {
        if (! $engine instanceof SkirmishEngine || $engine->isFinished()) {
            return false;
        }
        $seat = $engine->awaitedSeat();
        $plans = $this->plans($engine, $seat);
        usort($plans, fn (array $a, array $b) => $b[0] <=> $a[0]);
        $pick = $plans[0] ?? null;
        if ($this->level === 'easy' && count($plans) > 2 && $engine->round % 3 === 0) {
            $pick = $plans[2];
        }
        try {
            foreach ($pick[1] ?? [] as $action) {
                array_push($this->events, ...$engine->act($seat, $action));
            }
            $line = $pick[1] ?? [];
            if ($line === [] || end($line)['type'] === 'move') {   // a walk, or nothing: the turn still has to be ended
                array_push($this->events, ...$engine->act($seat, ['type' => 'end_turn']));
            }
        } catch (RuleViolation) {
            return false;
        }

        return true;
    }

    /**
     * The actions of the plan it would play for a seat, one at a time (an Expedition's stand-in plays them one by one).
     *
     * @return list<array<string, mixed>>
     */
    public function planFor(SkirmishEngine $engine, int $seat): array
    {
        $plans = $this->plans($engine, $seat);
        usort($plans, fn (array $a, array $b) => $b[0] <=> $a[0]);
        $line = $plans[0][1] ?? [];

        return $line === [] || end($line)['type'] === 'move' ? [...$line, ['type' => 'end_turn']] : $line;
    }

    public function step(GameEngine $engine): bool
    {
        return $this->act($engine);
    }

    public function takeEvents(): array
    {
        [$out, $this->events] = [$this->events, []];

        return $out;
    }

    /** @return list<array{0: float, 1: list<array<string, mixed>>}> */
    private function plans(SkirmishEngine $e, int $seat): array
    {
        $plans = [];
        foreach ($e->living($seat) as $p) {
            if ($e->cannotAct($p) !== null) {
                continue;
            }
            foreach ([null, ...array_keys($e->reachable($p))] as $to) {
                $base = $to === null ? [] : [['type' => 'move', 'piece' => $p, 'to' => $to]];
                $after = $this->play($e, $base);
                if ($after === null) {
                    continue;
                }
                $finishers = [[]];
                foreach ($after->attackTargets($p) as $t) {
                    $finishers[] = [['type' => 'attack', 'piece' => $p, 'target' => $t]];
                }
                $ab = $after->abilityTargets($p);
                if ($ab === []) {
                    $finishers[] = [['type' => 'ability', 'piece' => $p]];
                }
                foreach ($ab ?? [] as $t) {
                    $finishers[] = [['type' => 'ability', 'piece' => $p, 'target' => $t]];
                }
                foreach ($finishers as $f) {
                    $line = [...$base, ...$f];
                    $end = $this->play($e, $line);
                    if ($end !== null) {
                        $plans[] = [$this->score($e, $end, $seat, $p), $line];
                    }
                }
            }
        }

        return $plans;
    }

    /** @param  list<array<string, mixed>>  $line */
    private function play(SkirmishEngine $e, array $line): ?SkirmishEngine
    {
        $copy = clone $e;   // the board is shared and never changes; the pieces are plain arrays, copied
        try {
            foreach ($line as $a) {
                $copy->act($copy->awaitedSeat(), $a);
            }
        } catch (RuleViolation) {
            return null;
        }

        return $copy;
    }

    private function score(SkirmishEngine $before, SkirmishEngine $after, int $seat, int $p): float
    {
        $score = 0.0;
        foreach ($after->pieces as $i => $piece) {
            $was = $before->pieces[$i];
            $delta = $was['hp'] - $piece['hp'];
            if ($piece['seat'] !== $seat) {
                $score += $delta * 1.0 + ($was['hex'] !== null && $piece['hex'] === null ? 6 : 0) + ($piece['rooted'] && ! $was['rooted'] ? 1 : 0);
            } else {
                $score -= $delta * 0.8;
            }
        }
        if ($after->isFinished()) {
            return $after->winnerSeat() === $seat ? 1000 : -1000;
        }
        $me = $after->pieces[$p];
        if ($me['hex'] === null) {
            return $score - 10;
        }
        $at = Hex::fromKey($me['hex']);
        $threat = 0;
        $nearest = 99;
        foreach ($after->pieces as $piece) {
            if ($piece['seat'] === $seat || $piece['hex'] === null) {
                continue;
            }
            $c = $after->stats($piece);
            $d = Hex::fromKey($piece['hex'])->distanceTo($at);
            $nearest = min($nearest, $d);
            $reach = $c['speed'] + max($c['range'], $piece['cd'] === 0 ? (int) ($c['ability']['range'] ?? 0) : 0);
            if ($d <= $reach) {
                $threat += max($c['attack'], $piece['cd'] <= 1 ? (int) ($c['ability']['amount'] ?? 0) : 0);
            }
        }
        $score -= $threat * 0.35 + ($threat >= $me['hp'] ? 3 : 0);
        $score -= 0.4 * $nearest;
        if ($after->overload && $me['hex'] === '0,0' && $me['hp'] < $me['max']) {
            $score += 0.8;
        }
        // stay inside the overload ring once it is near, and do not sit still for nothing
        $rules = $after->rules()->d;
        foreach ($after->living($seat) as $i) {
            if ($after->overload && $after->round >= (int) $rules['overload_from'] - 1 && Hex::fromKey((string) $after->pieces[$i]['hex'])->distanceTo(new Hex(0, 0)) > (int) $rules['overload_radius']) {
                $score -= $i === $p ? 1.5 : 0.5;
            }
        }
        if ($before->pieces[$p]['hex'] === $me['hex'] && $score <= 0) {
            $score -= 1;
        }

        return $score;
    }
}
