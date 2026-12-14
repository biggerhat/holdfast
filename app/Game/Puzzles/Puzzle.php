<?php

namespace App\Game\Puzzles;

use App\Game\Cards\CardRegistry;
use App\Game\Engine\Event;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A Holdfast puzzle (`resources/game/puzzles.json`): a set position on a small board, your turn, and a goal to reach
 * before it ends. You are seat 1; the other side (seat 2) has no Energy and no cards unless the puzzle says otherwise,
 * and every window it is offered is passed for it, so a puzzle plays out the same every time.
 *
 * A definition:
 *   id, title, difficulty (1 to 3), goal {kind: defeat} | {kind: tiles, count: n}, text, hint,
 *   board {radius, terrain {hex: kind}, walls [a|b]},
 *   you / them {champion, coach, sponsor, hex, health?, energy, hand [card ids], draw? [card ids], equipment? [{card, charge}], owned? [hexes]},
 *   solution: the actions of one way through, as play() takes them (checked by the tests).
 */
final class Puzzle
{
    public const YOU = 1;

    public const THEM = 2;

    /** Cards dealt below the hand so a card that draws always draws something known. */
    private const FILLER = 'advance';

    /** @param  array<string, mixed>  $def */
    public function __construct(public readonly array $def) {}

    public function id(): string
    {
        return $this->def['id'];
    }

    /** The goal in words, for the list and the match panel. */
    public function goalText(): string
    {
        return match ($this->def['goal']['kind']) {
            'defeat' => 'Defeat the enemy Champion this turn.',
            'tiles' => "Hold {$this->def['goal']['count']} tiles by the end of this turn.",
            default => '',
        };
    }

    /** The position, ready for your first action. */
    public function build(CardRegistry $registry): GameMatch
    {
        $you = $this->def['you'];
        $them = $this->def['them'];
        $rules = RuleSet::default(['map' => 'classic', 'mapSeed' => 1, 'lateSeatTiles' => 0]);
        $stats = [self::YOU => $registry->championStats($you['champion']), self::THEM => $registry->championStats($them['champion'])];
        $decks = [
            self::YOU => $registry->buildDeck($you['champion'], $you['coach'], $you['sponsor']),
            self::THEM => $registry->buildDeck($them['champion'], $them['coach'], $them['sponsor']),
        ];
        [$match] = GameMatch::start($rules, [self::YOU, self::THEM], $stats, $decks, $registry, self::rng(), null, true);
        $s = $match->toArray();

        $radius = (int) $this->def['board']['radius'];
        $owners = [];
        for ($q = -$radius; $q <= $radius; $q++) {
            for ($r = max(-$radius, -$q - $radius); $r <= min($radius, -$q + $radius); $r++) {
                $owners["{$q},{$r}"] = null;
            }
        }
        foreach ([self::YOU => $you, self::THEM => $them] as $seat => $side) {
            foreach ($side['owned'] ?? [] as $hex) {
                $owners[$hex] = $seat;
            }
        }
        $s['board'] = ['owners' => $owners, 'unclaimable' => [], 'terrain' => $this->def['board']['terrain'] ?? [], 'traps' => [], 'structures' => [], 'walls' => array_map(function (string $edge) {
            $ends = explode('|', $edge);
            sort($ends, SORT_STRING);   // the engine's own order (HexMap::edgeKey)

            return implode('|', $ends);
        }, $this->def['board']['walls'] ?? [])];

        foreach ($s['players'] as $i => $p) {
            $side = $p['id'] === self::YOU ? $you : $them;
            $p['hex'] = $p['start'] = $side['hex'];
            $p['health'] = $side['health'] ?? $p['stats']['health'];
            $p['energy'] = $side['energy'] ?? 0;
            $hand = $side['hand'] ?? [];
            $draw = $side['draw'] ?? array_fill(0, 10, self::FILLER);
            $gear = $side['equipment'] ?? [];
            $cards = [...$hand, ...$draw, ...array_column($gear, 'card')];
            $n = count($hand);
            $p['deck'] = [
                'cards' => $cards === [] ? [] : array_combine(range(1, count($cards)), $cards),
                'hand' => $n === 0 ? [] : range(1, $n),
                'draw' => $draw === [] ? [] : range($n + 1, $n + count($draw)),
                'discard' => [], 'removed' => [],
            ];
            $p['equipment'] = array_map(fn (array $g, int $k) => ['instance' => $n + count($draw) + $k + 1, 'card' => $g['card'], 'charge' => $g['charge'] ?? 0], $gear, array_keys($gear));
            $p['drones'] = [];
            $p['dug_in'] = false;
            $s['players'][$i] = $p;
            if ($p['id'] === self::YOU) {
                $s['active'] = $i;
            }
        }
        $s['round'] = 1;
        $s['phase'] = Phase::Play->value;
        $s['moved'] = 0;
        $s['has_moved'] = false;
        $s['built'] = false;
        $s['turn'] = ['cards' => 0, 'attacks' => 0];
        $s['bonus'] = 0;
        $s['bonus_range'] = 0;
        $s['winner'] = null;
        $s['pending'] = null;

        return GameMatch::fromArray($s, $registry, self::rng());
    }

    /** Randomness is fixed, so a puzzle never deals differently. */
    public static function rng(): Randomizer
    {
        return new Randomizer(new Mt19937(7));
    }

    /** 'solved', 'failed' or 'playing'. */
    public function status(GameMatch $m): string
    {
        $them = $m->players[self::THEM];
        $met = match ($this->def['goal']['kind']) {
            'defeat' => $them->deaths > 0 || $them->eliminated || $them->hex === null,
            'tiles' => $m->board->countOwnedBy(self::YOU) >= (int) $this->def['goal']['count'],
            default => throw new \InvalidArgumentException("Unknown goal {$this->def['goal']['kind']}."),
        };
        if ($met) {
            return 'solved';
        }
        $you = $m->players[self::YOU];
        if ($m->isFinished() || $you->hex === null || $you->deaths > 0 || ($m->pending === null && $m->activePlayerId() !== self::YOU)) {
            return 'failed';
        }

        return 'playing';
    }

    /**
     * Answer everything the other side is asked: pass every window, concede every Power Struggle. It never answers for you.
     *
     * @return list<Event>
     */
    public static function settle(GameMatch $m): array
    {
        $events = [];
        for ($guard = 0; $m->pending !== null && $guard < 12; $guard++) {
            $who = $m->reactionResponder();
            if ($who !== self::THEM) {
                break;
            }
            try {
                $events = [...$events, ...($m->stage() === 'struggle' ? $m->concede($who) : $m->passReaction($who))];
            } catch (RuleViolation) {
                break;
            }
        }

        return $events;
    }

    /**
     * An action written with card ids (as the solution is) made into one the engine takes: `card` becomes the instance in
     * your hand, or in play for equipment; `to` becomes a path.
     *
     * @param  array<string, mixed>  $a
     * @return array<string, mixed>
     */
    public static function resolve(GameMatch $m, array $a): array
    {
        if (isset($a['card'])) {
            $deck = $m->players[self::YOU]->deck;
            if ($a['card'] === 'signature') {
                $a['instance'] = GameMatch::SIGNATURE_ACTION;
            } else {
                $pool = $a['type'] === 'cash_in' ? array_column($m->players[self::YOU]->equipment, 'instance') : $deck->hand;
                $a['instance'] = current(array_filter($pool, fn (int $i) => $m->cardIdOf(self::YOU, $i) === $a['card'])) ?: throw new RuleViolation("{$a['card']} is not in hand.");
            }
            unset($a['card']);
        }
        if ($a['type'] === 'move' && isset($a['to'])) {
            $a['path'] = array_map(fn (Hex $h) => $h->key(), Solver::path($m, self::YOU, Hex::fromKey($a['to'])) ?? throw new RuleViolation("No way to {$a['to']}."));
            unset($a['to']);
        }
        if (in_array($a['type'], ['deploy_drone', 'move_drone'], true) && isset($a['to'])) {
            $a['hex'] = $a['to'];
            unset($a['to']);
        }

        return $a;
    }
}
