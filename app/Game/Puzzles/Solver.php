<?php

namespace App\Game\Puzzles;

use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

/**
 * Searches a puzzle's turn for every way to reach its goal, up to a number of actions: each card in hand (and the
 * signature) on each target it allows, each tile you can walk to, each pitch and each discharge of equipment. Positions
 * reached twice are searched once. For checking puzzles: that one can be solved, how short the shortest way is, and how
 * many ways there are (a puzzle with dozens of ways is not much of a puzzle).
 */
final class Solver
{
    /** @var array<string, true> positions already searched, with the actions they had left */
    private array $seen = [];

    /** @var list<list<array<string, mixed>>> */
    public array $solutions = [];

    public int $nodes = 0;

    public function __construct(private readonly Puzzle $puzzle, private readonly int $maxActions = 6, private readonly int $maxSolutions = 50) {}

    /**
     * The shortest ways: every line of one action is tried, then of two, and so on, and the search stops at the first
     * length that has any.
     *
     * @return list<list<array<string, mixed>>>
     */
    public function solve(GameMatch $m): array
    {
        // a position searched before with as many actions left, and no way found, has none: it is not searched again
        for ($depth = 1; $depth <= $this->maxActions && $this->solutions === []; $depth++) {
            $this->search($m, [], $depth);
        }

        return $this->solutions;
    }

    /**
     * The ideas among the solutions found: which cards were played or pitched, as a set (the order, the targets and
     * where you walked left out: jumping to one tile or the next is the same idea).
     *
     * @return list<string>
     */
    public function ideas(): array
    {
        $out = [];
        foreach ($this->solutions as $line) {
            $plays = array_map(fn (array $a) => $a['type'].' '.($a['card'] ?? ''), array_filter($line, fn (array $a) => $a['type'] !== 'move'));
            sort($plays);
            $out[implode(', ', $plays)] = true;
        }

        return array_keys($out);
    }

    /** @param  list<array<string, mixed>>  $line */
    private function search(GameMatch $m, array $line, int $left): void
    {
        if (count($this->solutions) >= $this->maxSolutions || $this->nodes > 600_000) {
            return;
        }
        $this->nodes++;
        $status = $this->puzzle->status($m);
        if ($status === 'solved') {
            $this->solutions[] = $line;

            return;
        }
        if ($status === 'failed' || $left === 0) {
            return;
        }
        $key = md5(json_encode($m->toArray()) ?: '').':'.$left;
        if (isset($this->seen[$key])) {
            return;
        }
        $this->seen[$key] = true;
        $walked = $line !== [] && end($line)['type'] === 'move';
        foreach ($this->actions($m) as [$action, $label]) {
            if ($walked && $action['type'] === 'move') {
                continue;   // one walk reaches anywhere two would
            }
            $copy = clone $m;
            try {
                $copy->act(Puzzle::YOU, $action);
                Puzzle::settle($copy);
            } catch (RuleViolation) {
                continue;
            }
            $this->search($copy, [...$line, $label], $left - 1);
        }
    }

    /** @return iterable<array{0: array<string, mixed>, 1: array<string, mixed>}> each action, and how a solution writes it */
    private function actions(GameMatch $m): iterable
    {
        $me = Puzzle::YOU;
        $p = $m->players[$me];
        foreach ([...$p->deck->hand, GameMatch::SIGNATURE_ACTION] as $instance) {
            $o = $m->cardOptions($me, $instance);
            if (! $o['playable']) {
                continue;
            }
            $card = $instance === GameMatch::SIGNATURE_ACTION ? 'signature' : $m->cardIdOf($me, $instance);
            $targets = [];
            foreach ($o['players'] as $pl) {
                $targets[] = ['target_player' => $pl];
            }
            foreach ([...$o['hexes'], ...$o['drones']] as $hex) {
                $targets[] = ['target_hex' => $hex];
            }
            foreach ($targets ?: [[]] as $t) {
                yield [['type' => 'play_card', 'instance' => $instance, ...$t], ['type' => 'play_card', 'card' => $card, ...$t]];
            }
        }
        foreach ($p->deck->hand as $instance) {
            yield [['type' => 'pitch', 'instance' => $instance], ['type' => 'pitch', 'card' => $m->cardIdOf($me, $instance)]];
        }
        foreach ($p->equipment as $e) {
            yield [['type' => 'cash_in', 'instance' => $e['instance']], ['type' => 'cash_in', 'card' => $e['card']]];
        }
        if ($m->hasPerk($me, 'swarm')) {
            // the Swarmkeeper's drones fly on movement: a new one beside the Champion or a drone, or one moved a tile
            $near = [];
            foreach ([$p->hex?->key(), ...$p->drones] as $from) {
                if ($from === null) {
                    continue;
                }
                foreach (array_filter(Hex::fromKey($from)->neighbors(), fn (Hex $h) => $m->board->grid->contains($h)) as $n) {
                    $near[$n->key()] = true;
                    if (in_array($from, $p->drones, true)) {
                        yield [['type' => 'move_drone', 'from' => $from, 'hex' => $n->key()], ['type' => 'move_drone', 'from' => $from, 'to' => $n->key()]];
                    }
                }
            }
            foreach (array_keys($near) as $hex) {
                yield [['type' => 'deploy_drone', 'hex' => $hex], ['type' => 'deploy_drone', 'to' => $hex]];
            }
        }
        foreach ($m->reachableHexes($me) as $to) {
            $path = self::path($m, $me, $to);
            if ($path !== null) {
                yield [['type' => 'move', 'path' => array_map(fn (Hex $h) => $h->key(), $path)], ['type' => 'move', 'to' => $to->key()]];
            }
        }
    }

    /**
     * The fewest-steps way from a player's tile to one they can reach, through tiles they can reach (the engine checks
     * the cost). Null when there is none.
     *
     * @return ?list<Hex>
     */
    public static function path(GameMatch $m, int $player, Hex $to): ?array
    {
        $from = $m->players[$player]->hex;
        if ($from === null) {
            return null;
        }
        $open = [];
        foreach ($m->reachableHexes($player) as $h) {
            $open[$h->key()] = true;
        }
        if (! isset($open[$to->key()])) {
            return null;
        }
        $prev = [$from->key() => null];
        $queue = [$from];
        while ($queue !== []) {
            $at = array_shift($queue);
            if ($at->key() === $to->key()) {
                $path = [];
                for ($k = $to->key(); $k !== $from->key(); $k = $prev[$k]) {
                    $path[] = Hex::fromKey($k);
                }

                return array_reverse($path);
            }
            foreach ($at->neighbors() as $n) {
                if (isset($open[$n->key()]) && ! array_key_exists($n->key(), $prev) && ! $m->board->hasWall($at, $n)) {
                    $prev[$n->key()] = $at->key();
                    $queue[] = $n;
                }
            }
        }

        return null;
    }
}
