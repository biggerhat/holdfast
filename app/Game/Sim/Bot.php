<?php

namespace App\Game\Sim;

use App\Game\Board\Terrain;
use App\Game\Cards\CardTarget;
use App\Game\Cards\CardType;
use App\Game\Cards\ContestClass;
use App\Game\Engine\Event;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use Random\Randomizer;

/**
 * A deliberately simple player used to balance-test the cards: it closes on the enemy, plays its dearest
 * affordable card at them, answers windows by chance and bids modestly. It is not smart, so the numbers it
 * produces show which decks are strong for a naive player, not what a skilled one would do.
 */
final class Bot
{
    /** @var list<string> card ids played, for the report */
    public array $played = [];

    /** @var array{turns: int, pitches: int, energy_left: int, hand_left: int} for the economy report */
    public array $stats = ['turns' => 0, 'pitches' => 0, 'energy_left' => 0, 'hand_left' => 0];

    /** Every event the bot's commands produced since it was last read, so a server can log what the bot did. @var list<\App\Game\Engine\Event> */
    public array $events = [];

    public const STYLES = ['expand', 'rush', 'hold', 'adaptive', 'objective'];

    /** easy: skips plays at random and takes a random good one. normal: takes the best by one-card look-ahead. (Searching the enemy's reply on top of that was tried and made no difference to win rate.) */
    public const LEVELS = ['easy', 'normal', 'hard'];

    /**
     * What the bot weighs. `normal` uses these as they stand; `hard` uses the set found by `holdfast:tune` (bot_weights.json),
     * which plays these tunables against each other until nothing beats the champion.
     *
     * @var array<string, float>
     */
    public const DEFAULTS = [
        // the table score
        'tile_own' => 2.0, 'tile_enemy' => 0.7, 'hp_own' => 1.0, 'hp_enemy' => 1.0,
        'energy_own' => 0.25, 'energy_enemy' => 0.25, 'hand_own' => 0.35, 'hand_enemy' => 0.35,
        'equip_own' => 1.5, 'equip_enemy' => 1.5, 'trap' => 1.2, 'ward' => 0.5, 'kill' => 8.0,
        'drone_own' => 1.4, 'drone_enemy' => 1.2, 'debuff' => 1.0, 'renown' => 0.7, 'deferred' => 0.8, 'charge' => 0.25, 'roots' => 0.8,
        // new terms, off by default
        'waste' => 0.0, 'progress' => 0.0, 'reach_out' => 0.0, 'reach_in' => 0.0, 'low_hp' => 0.0, 'core' => 0.0,
        // decisions
        'bid_max' => 4.0, 'bid_prob' => 0.7, 'contest_prob' => 0.4, 'hold_energy' => 3.0, 'noise' => 0.4, 'engage' => 0.0,
    ];

    /** @var array<string, float> */
    private array $w;

    /** expand: take new ground every step. rush: close on the enemy and fight. hold: stay near home and take ground beside what is already ours. */
    /** @param  array<string, float>  $weights overrides of DEFAULTS, for tuning */
    public function __construct(private readonly Randomizer $rng, public readonly string $style = 'expand', public readonly string $level = 'normal', array $weights = [])
    {
        $this->w = [...self::DEFAULTS, ...($level === 'hard' ? self::tuned() : []), ...$weights];
    }

    /** The weights `holdfast:tune` found, or none if it has not been run. @return array<string, float> */
    public static function tuned(): array
    {
        static $found = null;
        if ($found === null) {
            $path = resource_path('game/bot_weights.json');
            $found = is_file($path) ? array_map('floatval', json_decode((string) file_get_contents($path), true) ?: []) : [];
        }

        return $found;
    }

    /** @param  list<Event>  $events */
    private function rec(array $events): void
    {
        array_push($this->events, ...$events);
        if ($this->single) {
            throw new StepDone; // one move made: stop here and let the caller wait before the next
        }
    }

    private bool $single = false;

    /**
     * Make exactly one move (one step, one card, ending the turn...) and stop, so a server can
     * pace a bot and let people watch it. Safe to call again and again: each call works out what is next.
     * Returns false when there was nothing it could do.
     */
    public function step(GameMatch $m): bool
    {
        $this->single = true;
        try {
            return $this->act($m);
        } catch (StepDone) {
            return true;
        } finally {
            $this->single = false;
        }
    }

    /** Take whatever the match is waiting for. Returns false when nothing could be done (a stuck game). */
    public function act(GameMatch $m): bool
    {
        if ($m->pending !== null) {
            return $this->respond($m, $m->reactionResponder());
        }
        $me = $m->activePlayerId();
        try {
            if ($m->phase === Phase::Respawn) {
                $options = $m->respawnOptions($me);
                $enemy = $this->enemyHex($m, $me);
                usort($options, fn (Hex $a, Hex $b) => $a->distanceTo($enemy) <=> $b->distanceTo($enemy));
                $back = $options[0];
                $others = array_values(array_filter($m->board->ownedBy($me), fn (Hex $h) => ! $h->equals($back)));
                usort($others, fn (Hex $a, Hex $b) => $b->distanceTo($back) <=> $a->distanceTo($back)); // give up the far-flung ones
                $this->rec($m->respawn($me, $back, array_slice($others, 0, $m->respawnTileCost($me))));

                return true;
            }
            if (! $m->hasMoved && ! $m->players[$me]->skipMoveThisTurn && ! ($this->styleNow($m, $me) !== 'expand' && $this->inRangeOfEnemy($m, $me))) {
                // not yet in weapon range: walk up first, then play cards (and spend what is left afterwards)
                $this->swarm($m, $me);
                $this->advance($m, $me);
            }
            $this->pitchToAfford($m, $me);
            $this->playCards($m, $me);
            $this->useEquipment($m, $me);
            $this->build($m, $me);
            if ($m->pending === null && ! $m->isFinished() && $m->activePlayerId() === $me) {
                if (! $this->kite($m, $me)) {
                    $this->advance($m, $me);   // spend what is left of the walking
                }
            }
            $this->stats['turns']++;
            $this->stats['pitches'] += $m->players[$me]->pitched;
            $this->stats['energy_left'] += $m->players[$me]->energy;
            $this->stats['hand_left'] += count($m->players[$me]->deck->hand);
            if ($m->pending === null && ! $m->isFinished() && $m->activePlayerId() === $me && $m->phase === Phase::Play) {   // a card may have ended the turn (and the next one is a respawn)
                $this->rec($m->endTurn($me));
            }

            return true;
        } catch (RuleViolation $e) {
            $this->lastViolation = $e->getMessage().(getenv('HOLDFAST_DEBUG_STUCK') ? ' @ '.implode(' < ', array_slice(array_map(fn ($t) => ($t['function'] ?? '').':'.($t['line'] ?? ''), $e->getTrace()), 0, 4)) : '');

            return false;
        }
    }

    /** Spend leftover Energy on a structure: Depots early, then a Tower beside the Champion, holders also wall the front. */
    private function build(GameMatch $m, int $me): void
    {
        if ($this->level === 'easy' || $m->builtThisTurn || $m->pending !== null || $m->isFinished() || $m->rules->maxStructures <= 0) {
            return;
        }
        $p = $m->players[$me];
        foreach ($m->board->allStructures() as $key => $s) {
            $h = Hex::fromKey($key);
            if ($s['owner'] !== $me && ! $m->areAllies($s['owner'], $me) && $m->board->ownerOf($h) === $me && $p->energy >= $m->structureCost($s['kind']) + 2) {
                try {
                    $this->rec($m->takeStructure($me, $h, $m->structuresOf($me) < $m->rules->maxStructures ? 'capture' : 'dismantle'));
                } catch (RuleViolation) {
                }

                return;
            }
        }
        $style = $this->styleNow($m, $me);
        $spare = $style === 'hold' ? 0 : 2;
        $mine = array_values(array_filter($m->board->ownedBy($me), fn (Hex $h) => $m->board->structureAt($h) === null && $m->championAt($h) === null));
        if ($p->hex === null || $mine === []) {
            return;
        }
        usort($mine, fn (Hex $a, Hex $b) => $a->distanceTo($p->hex) <=> $b->distanceTo($p->hex));
        $depots = $m->depotIncome($me);
        $towers = $m->structuresOf($me) - $depots;
        $kind = null;
        if ($depots === 0 && $m->round < 14) {
            $kind = 'depot';
        } elseif ($towers === 0 && $m->structuresOf($me) < $m->rules->maxStructures) {
            $kind = 'tower';
        } elseif ($style === 'hold') {
            $kind = 'barricade';
        }
        if ($kind === null || $p->energy < $m->structureCost($kind) + $spare) {
            return;
        }
        try {
            if ($kind === 'barricade') {
                $enemy = $this->enemyHex($m, $me);
                foreach ($mine as $h) {
                    foreach ($m->board->grid->neighbors($h) as $n) {
                        if (! $m->board->hasWall($h, $n) && $n->distanceTo($enemy) < $h->distanceTo($enemy) && $h->distanceTo($p->hex) <= 2) {
                            $this->rec($m->buildStructure($me, 'barricade', $h, $n));

                            return;
                        }
                    }
                }

                return;
            }
            $this->rec($m->buildStructure($me, $kind, $mine[0]));
        } catch (RuleViolation) {
        }
    }

    /** A Swarmkeeper spends some of its movement launching drones toward the enemy, keeping a couple of steps for itself. */
    private function swarm(GameMatch $m, int $me): void
    {
        $p = $m->players[$me];
        if (! $m->hasPerk($me, 'swarm') || $p->skipMoveThisTurn) {
            return;
        }
        $enemy = $this->enemyHex($m, $me);
        for ($i = 0; $i < 3 && $m->slotsUsed($me) < $m->slotCapacity($me) && $m->remainingMovement($me) > 2; $i++) {
            $best = null;
            foreach ([$p->hex, ...array_map(Hex::fromKey(...), $p->drones)] as $origin) {
                foreach ($m->board->grid->neighbors($origin) as $n) {
                    if ($m->championAt($n) === null && $m->board->isPassable($n) && $this->leavesWayOut($m, $p->hex, $n) && ($best === null || $n->distanceTo($enemy) < $best->distanceTo($enemy))) {
                        $best = $n;
                    }
                }
            }
            if ($best === null) {
                return;
            }
            try {
                $this->rec($m->deployDrone($me, $best));
            } catch (RuleViolation) {
                return;
            }
        }
    }

    /** A drone dropped on $n must not wall the Champion in: at least one other open neighbour has to remain. */
    private function leavesWayOut(GameMatch $m, Hex $me, Hex $n): bool
    {
        if ($n->distanceTo($me) !== 1) {
            return true;
        }
        $free = 0;
        foreach ($m->board->grid->neighbors($me) as $o) {
            $free += ! $o->equals($n) && $m->championAt($o) === null && $m->board->isPassable($o) && ! $m->board->hasWall($me, $o) ? 1 : 0;
        }

        return $free >= 1;
    }

    private function inRangeOfEnemy(GameMatch $m, int $me): bool
    {
        $p = $m->players[$me];

        return $p->hex !== null && $this->enemyHex($m, $me)->distanceTo($p->hex) <= $m->rangeOf($me, false);
    }

    private function enemyHex(GameMatch $m, int $me): Hex
    {
        // the nearest enemy still on the board (on a big board the first one in seat order can be across the map)
        $from = $m->players[$me]->hex ?? $m->players[$me]->startHex;
        $best = null;
        foreach ($m->players as $id => $p) {
            if ($id !== $me && ! $m->areAllies($me, $id) && $p->hex !== null && ($best === null || $p->hex->distanceTo($from) < $best->distanceTo($from))) {
                $best = $p->hex;
            }
        }

        return $best ?? $m->players[$me]->startHex;
    }

    private function advance(GameMatch $m, int $me): void
    {
        $p = $m->players[$me];
        for ($i = 0; $i < 8 && $p->hex !== null; $i++) {
            $enemy = $this->enemyHex($m, $me);
            $here = $p->hex->distanceTo($enemy);
            if ($m->remainingMovement($me) <= 0) {
                return;
            }
            $best = null;
            $bestScore = null;
            foreach ($m->reachableHexes($me) as $h) {
                if ($h->distanceTo($p->hex) !== 1) {
                    continue;
                }
                $score = $this->stepScore($m, $me, $h, $enemy) + $this->rng->getInt(0, 2);
                if ($bestScore === null || $score < $bestScore) {
                    [$best, $bestScore] = [$h, $score];
                }
            }
            if ($best === null || $bestScore >= 20) {
                return; // nothing worth walking to: stay put
            }
            try {
                $this->rec($m->move($me, [$best]));
            } catch (RuleViolation) {
                return;
            }
            if ($m->isFinished()) {
                return;
            }
        }
    }

    /**
     * Free movement, ranged Champions: after shooting, step back out of the enemy's reach (its range plus its Speed)
     * while staying as close to the edge of my own range as possible. Returns whether it walked.
     */
    private function kite(GameMatch $m, int $me): bool
    {
        $p = $m->players[$me];
        if ($p->hex === null || $p->stats->range < 2 || $m->remainingMovement($me) <= 0) {
            return false;
        }
        $foe = null;
        foreach ($m->players as $id => $o) {
            if ($id !== $me && ! $m->areAllies($me, $id) && $o->hex !== null && $o->isAlive() && ($foe === null || $o->hex->distanceTo($p->hex) < $foe->hex->distanceTo($p->hex))) {
                $foe = $o;
            }
        }
        if ($foe === null) {
            return false;
        }
        if ($p->health > $foe->health) {
            return false;   // ahead on Health: keep up the pressure and the tiles
        }
        $threat = $foe->stats->range + $foe->stats->speed;
        $walked = false;
        for ($i = 0; $i < 6 && $p->hex !== null && $m->remainingMovement($me) > 0; $i++) {
            $here = $this->walkDistance($m, $p->hex, $foe->hex);
            if ($here > $threat) {
                break;
            }
            $best = null;
            $bestD = $here;
            foreach ($m->reachableHexes($me) as $h) {
                if ($h->distanceTo($p->hex) !== 1) {
                    continue;
                }
                $d = $this->walkDistance($m, $h, $foe->hex);
                if ($d > $bestD) {
                    [$best, $bestD] = [$h, $d];
                }
            }
            if ($best === null) {
                break;
            }
            try {
                $this->rec($m->move($me, [$best]));
            } catch (RuleViolation) {
                break;
            }
            $walked = true;
            if ($m->isFinished() || $p->hex === null || $foe->hex === null) {
                break;
            }
        }

        return $walked;
    }

    /** Steps to walk from one hex to another, going round walls and rock. Plain hex distance when the board has no walls. */
    private function walkDistance(GameMatch $m, Hex $from, Hex $to): int
    {
        if ($m->board->walls() === []) {
            return $from->distanceTo($to);
        }
        $seen = [$from->key() => 0];
        $queue = [$from];
        while ($queue) {
            $h = array_shift($queue);
            if ($h->equals($to)) {
                return $seen[$h->key()];
            }
            foreach ($m->board->grid->neighbors($h) as $n) {
                if (! isset($seen[$n->key()]) && ($n->equals($to) || $m->board->isPassable($n)) && ! $m->board->hasWall($h, $n)) {
                    $seen[$n->key()] = $seen[$h->key()] + 1;
                    $queue[] = $n;
                }
            }
        }

        return $from->distanceTo($to) + 6;   // no way through at all
    }

    /** Lower is better; 20 or more means "not worth moving for". */
    private function stepScore(GameMatch $m, int $me, Hex $h, Hex $enemy): float
    {
        $p = $m->players[$me];
        $unowned = $m->board->ownerOf($h) !== $me;
        $past = max(0, $this->walkDistance($m, $h, $enemy) - $p->stats->range); // how far outside weapon range
        $style = $this->styleNow($m, $me);
        if ($style === 'objective') {
            $goal = $this->objectiveDistance($m, $me, $h);
            if ($goal !== null) {
                return min(19, $goal * 3);   // head for the prize, claiming what lies on the way
            }
            $style = 'expand';
        }
        if ($style === 'rush') {
            return min(19, $past * 4 + ($unowned ? 0 : 3)); // 20 means "stay put", so far-off enemies must never reach it
        }
        if ($style === 'hold') {
            if ($past <= 3) {
                return min(19, $past * 4 + ($unowned ? 0 : 3));   // an intruder is close: go and deal with it
            }
            if (! $unowned || $h->distanceTo($p->startHex) > 3 + intdiv($m->round, 6)) {
                return 20;
            }
            $mine = 0;
            foreach ($h->neighbors() as $n) {
                $mine += $m->board->grid->contains($n) && $m->board->ownerOf($n) === $me ? 1 : 0;
            }

            return 6 - $mine;
        }

        if (! $unowned) {
            return $past > 0 && $this->walkDistance($m, $h, $enemy) < $this->walkDistance($m, $p->hex, $enemy) ? 12 + min(5, $past) : 20;   // nothing new beside me: walk through my own ground toward the enemy, but stand once in range
        }

        return min(5, $past) * 3 - ($past === 0 ? $this->w['engage'] : 0.0);   // at most 15, so a little jitter never reaches 20 ("stay put")
    }

    /** The style being played right now: the adaptive bot expands until a fight is close and it is not losing, then hunts. */
    private function styleNow(GameMatch $m, int $me): string
    {
        if ($this->style !== 'adaptive') {
            return $this->style;
        }
        $p = $m->players[$me];
        $weakest = 99;
        foreach ($m->players as $id => $o) {
            if ($id !== $me && ! $m->areAllies($me, $id) && $o->isAlive()) {
                $weakest = min($weakest, $o->health);
            }
        }

        return $this->nearestEnemyDistance($m, $me) <= $p->stats->range + 3 && $p->health >= $weakest - 2 ? 'rush' : 'expand';
    }

    /** Steps to the nearest prize still to be had (Reactor Core not yet mine, an untapped Energy Well, a Comms Array not yet mine) after standing on $h, or null if none is left. */
    private function objectiveDistance(GameMatch $m, int $me, Hex $h): ?int
    {
        $best = null;
        foreach ([Terrain::ReactorCore, Terrain::EnergyWell, Terrain::CommsArray] as $kind) {
            foreach ($m->board->tilesOf($kind) as $tile) {
                if ($kind !== Terrain::EnergyWell && $m->board->ownerOf($tile) === $me) {
                    continue;
                }
                $d = $this->walkDistance($m, $h, $tile);
                $best = $best === null ? $d : min($best, $d);
            }
        }

        return $best;
    }

    /** Why the last turn could not be taken, for the simulator's stuck report. */
    public ?string $lastViolation = null;

    /** Set once the bot has nothing else to play this turn: cards that end the turn become playable. */
    private bool $closing = false;

    private function playCards(GameMatch $m, int $me): void
    {
        $this->closing = false;
        for ($i = 0; $i < 12 && $m->pending === null && ! $m->isFinished() && $m->activePlayerId() === $me; $i++) {
            $play = $this->bestPlay($m, $me);
            if ($play === null) {
                if ($this->closing) {
                    $this->closing = false;

                    return;
                }
                // nothing else worth playing: spend the walking, then a card that ends the turn goes last
                $this->closing = true;
                if (! $m->players[$me]->skipMoveThisTurn && ! $this->kite($m, $me)) {
                    $this->advance($m, $me);
                }

                continue;
            }
            [$instance, $target, $id] = $play;
            try {
                $this->rec($m->playCard($me, $instance, $target));
                $this->played[] = $id;
            } catch (RuleViolation) {
                return;
            }
        }
    }

    /** Asked to answer a card: if a Reaction is held but short of Energy, pitch a spare card to afford it. */
    private function pitchForReaction(GameMatch $m, int $who): void
    {
        if ($m->pitchesLeft($who) < 1) {
            return;
        }
        $p = $m->players[$who];
        foreach ($p->deck->hand as $i) {
            $c = $m->registry->card($p->deck->definitionId($i));
            if ($c->type !== CardType::Reaction || ($m->cardOptions($who, $i)['reason'] ?? '') !== 'Not enough Energy.') {
                continue;
            }
            $need = $c->cost - $p->energy;
            foreach ($p->deck->hand as $j) {
                $o = $m->registry->card($p->deck->definitionId($j));
                if ($j !== $i && $o->pitch >= $need && $o->type !== CardType::Reaction) {
                    $this->rec($m->pitch($who, $j));
                    $this->stats['pitches']++;

                    return;
                }
            }
        }
    }

    /** Pitch the cheapest-to-lose card that makes the best card in hand affordable, if there is one. */
    private function pitchToAfford(GameMatch $m, int $me): void
    {
        if ($m->pitchesLeft($me) < 1) {
            return;
        }
        $p = $m->players[$me];
        $want = null;
        foreach ($p->deck->hand as $i) {
            $c = $m->registry->card($p->deck->definitionId($i));
            $o = $m->cardOptions($me, $i);
            // only worth chasing: a card that would be playable but for Energy (or equipment slots, which pitching cannot fix)
            if ($c->type !== CardType::Reaction && $c->cost > $p->energy && ($o['reason'] ?? '') === 'Not enough Energy.' && ($want === null || $c->cost > $want->cost)) {
                $want = $c;
                $wantInstance = $i;
            }
        }
        if ($want === null || $want->cost - $p->energy > 2) {
            $this->pitchDeadWeight($m, $me);

            return;
        }
        $need = $want->cost - $p->energy;
        $best = null;
        foreach ($p->deck->hand as $i) {
            $c = $m->registry->card($p->deck->definitionId($i));
            if ($i !== $wantInstance && $c->pitch >= $need && ($best === null || [$c->cost, $c->pitch] < [$best[1]->cost, $best[1]->pitch])) {
                $best = [$i, $c];
            }
        }
        if ($best !== null) {
            try {
                $this->rec($m->pitch($me, $best[0]));
            } catch (RuleViolation) {
                // not possible right now
            }
        }
    }

    /** Nothing to afford: pitch the card least likely to be used, which frees a slot to draw a live one. */
    private function pitchDeadWeight(GameMatch $m, int $me): void
    {
        $p = $m->players[$me];
        $reactions = 0;
        $dead = null;
        foreach ($p->deck->hand as $i) {
            $c = $m->registry->card($p->deck->definitionId($i));
            $isReaction = $c->type === CardType::Reaction;
            $reactions += $isReaction ? 1 : 0;
            $useless = $c->pitch > 0 && ($isReaction ? $reactions > 2 : ! $m->cardOptions($me, $i)['playable']);
            if ($useless && ($dead === null || $c->pitch > $dead[1])) {
                $dead = [$i, $c->pitch];
            }
        }
        if ($dead !== null && count($p->deck->hand) >= 4) {
            try {
                $this->rec($m->pitch($me, $dead[0]));
            } catch (RuleViolation) {
                // not possible right now
            }
        }
    }

    /** Cash in what is ready, then bank spare Energy (keeping a little back for struggles) into the nearest cash-in. */
    private function useEquipment(GameMatch $m, int $me): void
    {
        if ($m->pending !== null || $m->isFinished() || $m->activePlayerId() !== $me) {
            return;
        }
        $p = $m->players[$me];
        try {
            foreach ($p->equipment as $item) {
                $cash = $m->registry->card($item['card'])->equipment['cash_in'] ?? null;
                if ($cash !== null && $item['charge'] >= $cash['cost'] && ! ($item['cashed'] ?? false)) {
                    $this->rec($m->cashIn($me, $item['instance']));
                    $this->played[] = $item['card'];
                }
            }
            foreach ($p->equipment as $item) {
                $cash = $m->registry->card($item['card'])->equipment['cash_in'] ?? null;
                $spare = $p->energy - (int) round($this->w['hold_energy']);
                $need = $cash === null ? 0 : $cash['cost'] - $item['charge'];
                if ($need > 0 && $spare > 0) {
                    $this->rec($m->charge($me, $item['instance'], min($spare, $need)));
                }
            }
        } catch (RuleViolation) {
            // nothing to do this turn
        }
    }

    /**
     * How good the table looks to $me: ground, Health, Energy and cards, minus the same for the enemy, plus a little for
     * what is set up (traps, equipment, wards, a rooted enemy). The bot plays whatever raises this the most.
     */
    private function value(GameMatch $m, int $me): float
    {
        $w = $this->w;
        $p = $m->players[$me];
        $mine = $m->board->countOwnedBy($me);
        $v = $w['tile_own'] * $mine + $w['hp_own'] * $p->health + $w['energy_own'] * $p->energy + $w['hand_own'] * count($p->deck->hand) + $w['ward'] * $p->ward + 0.2 * $p->peek;
        $v += $w['equip_own'] * count($p->equipment) + $w['trap'] * count($m->board->trapsOf($me)) + 0.3 * ($m->activePlayerId() === $me ? $m->bonusMovement : 0);
        $v += 1.0 * count($p->spy) + 0.8 * $p->bonusPitch + $w['drone_own'] * count($p->drones) + $this->cloakWorth($m, $me) + ($p->veiled ? 0.3 : 0.0) + $w['renown'] * $p->renown + $this->forecastWorth($m, $me) + $w['deferred'] * array_sum(array_column($p->deferred, 'amount')) + $w['charge'] * array_sum(array_column($p->equipment, 'charge'));
        if ($m->hasPerk($me, 'roots')) {
            $v += $w['roots'] * count(array_filter($m->board->tilesOf(Terrain::Forest), fn (Hex $h) => $m->board->ownerOf($h) === $me));   // thickets that slow the enemy and speed me
        }
        if ($w['waste'] !== 0.0) {
            $v -= $w['waste'] * max(0, $p->energy - ($m->energyCapOf($me) - $m->rules->energyPerTurn));   // Energy past what next turn's income can fit is lost
        }
        if ($w['progress'] !== 0.0) {
            $need = max(1, $m->rules->tilesToWin($m->board->claimableCount()));
            $v += $w['progress'] * 10 * ($mine / $need) ** 2;   // the closer to winning on ground, the more each tile is worth
        }
        if ($w['low_hp'] !== 0.0) {
            $v -= $w['low_hp'] * max(0, 5 - $p->health);
        }
        if ($w['core'] !== 0.0) {
            foreach ($m->board->tilesOf(Terrain::ReactorCore) as $core) {
                $v += $w['core'] * ($m->board->ownerOf($core) === $me ? 1 : 0);
            }
        }
        foreach ($m->players as $id => $o) {
            if ($id === $me || $o->eliminated || $m->areAllies($me, $id)) {
                continue;
            }
            $v -= $w['drone_enemy'] * count($o->drones) + $w['tile_enemy'] * $m->board->countOwnedBy($id) + $w['energy_enemy'] * $o->energy + $w['hand_enemy'] * count($o->deck->hand) + $w['equip_enemy'] * count($o->equipment);
            $v += $o->isAlive() ? -$w['hp_enemy'] * $o->health + $w['debuff'] * (($o->rooted ? 3.0 : 0.0) + ($o->silenced ? 1.5 : 0.0) + 0.9 * $o->handCut) + (($p->hex !== null && $o->hex !== null && $p->hex->distanceTo($o->hex) <= 3 ? 0.6 : 0.3) * $o->bounty) : $w['kill'];   // a fallen enemy is a big swing
            if ($o->isAlive() && $p->hex !== null && $o->hex !== null && ($w['reach_out'] !== 0.0 || $w['reach_in'] !== 0.0)) {
                $d = $p->hex->distanceTo($o->hex);
                $v += $w['reach_out'] * ($d <= $p->stats->range + $m->speedOf($me) ? 1 : 0) - $w['reach_in'] * ($d <= $o->stats->range + $m->speedOf($id) ? 1 : 0);
            }
            if ($w['low_hp'] !== 0.0 && $o->isAlive()) {
                $v += $w['low_hp'] * max(0, 5 - $o->health);
            }
        }

        return $v;
    }

    private function nearestEnemyDistance(GameMatch $m, int $me): int
    {
        $from = $m->players[$me]->hex;

        return $from === null ? 9 : $this->enemyHex($m, $me)->distanceTo($from);
    }

    /** Hidden from range beyond 1: worth most when the enemy is not already next to me. */
    private function cloakWorth(GameMatch $m, int $me): float
    {
        return $m->players[$me]->cloaked ? ($this->nearestEnemyDistance($m, $me) > 1 ? 2.0 : 0.4) : 0.0;
    }

    /** A forecast pays only if it comes true: what it is worth is the chance of that times what it pays. */
    private function forecastWorth(GameMatch $m, int $me): float
    {
        $f = $m->players[$me]->forecast;
        if ($f === null) {
            return 0.0;
        }
        $d = $this->nearestEnemyDistance($m, $me);
        $p = match ($f['kind']) {
            'attack' => 0.75,
            'quiet' => 0.25,
            'barrage' => 0.35,
            'rush' => $d > 3 ? 0.5 : 0.2,
            'approach' => $d <= 5 ? 0.55 : 0.25,
            default => 0.3,
        };

        return $p * (0.9 * ($f['draw'] ?? 0) + 0.5 * ($f['heal'] ?? 0) + 1.0 * ($f['damage'] ?? 0));
    }

    /** Run a card on a copy of the match, letting every window close with a pass, and say how much better the table looks. */
    private function tryPlay(GameMatch $m, int $me, int $instance, ?CardTarget $target, float $base): ?float
    {
        $copy = clone $m;
        try {
            $copy->playCard($me, $instance, $target);
            for ($guard = 0; $copy->pending !== null && $guard < 8; $guard++) {
                $copy->stage() === 'struggle' ? $copy->concede($copy->reactionResponder()) : $copy->passReaction($copy->reactionResponder());
            }
        } catch (RuleViolation) {
            return null;
        }

        return $copy->pending === null ? $this->value($copy, $me) - $base : null;
    }

    /**
     * Every play available right now with how much it lifts the table.
     *
     * @return list<array{0: int, 1: ?CardTarget, 2: string, 3: float}>
     */
    private function candidates(GameMatch $m, int $me): array
    {
        $base = $this->value($m, $me);
        $found = [];
        foreach ([...$m->players[$me]->deck->hand, GameMatch::SIGNATURE_ACTION] as $instance) {
            $o = $m->cardOptions($me, $instance);
            if (! $o['playable']) {
                continue;
            }
            $id = $m->cardIdOf($me, $instance);
            $card = $m->registry->card($id);
            if ($card->endsTurn && ! $this->closing) {
                continue;   // a card that ends the turn is played last
            }
            $takesGear = $m->hasEffect($card, 'destroy_equipment') || $m->hasEffect($card, 'steal_equipment');
            $targets = match (true) {
                $o['players'] !== [] || ($o['drones'] ?? []) !== [] => [
                    ...$this->enemyTargets($m, $o['players'], $takesGear),
                    ...array_map(fn (string $k) => new CardTarget(hex: Hex::fromKey($k)), $o['drones'] ?? []),
                ],
                $o['hexes'] !== [] => array_map(fn (string $k) => new CardTarget(hex: Hex::fromKey($k)), $this->sample($o['hexes'], 6)),
                default => [null],
            };
            foreach ($targets as $target) {
                $gain = $this->tryPlay($m, $me, $instance, $target, $base);
                if ($gain !== null) {
                    $found[] = [$instance, $target, $id, $gain];
                }
            }
        }

        return $found;
    }

    /** @param  list<int>  $players @return list<CardTarget> A card that takes gear is tried against each piece of it. */
    private function enemyTargets(GameMatch $m, array $players, bool $takesGear): array
    {
        $out = [];
        foreach ($players as $pl) {
            $gear = $m->players[$pl]->equipment;
            if ($takesGear && $gear !== []) {
                foreach ($gear as $e) {
                    $out[] = new CardTarget(player: $pl, item: $e['instance']);
                }
            } else {
                $out[] = new CardTarget(player: $pl, item: $gear[0]['instance'] ?? null);
            }
        }

        return $out;
    }

    /** The best card to play now, with its target: whatever lifts the table most (it must lift it at all). @return ?array{0: int, 1: ?CardTarget, 2: string} */
    private function bestPlay(GameMatch $m, int $me): ?array
    {
        $found = $this->candidates($m, $me);
        if ($this->level === 'easy') {
            $okay = array_values(array_filter($found, fn ($c) => $c[3] > 0.1));

            return $okay === [] || $this->rng->getInt(0, 99) < 25 ? null : array_slice($okay[$this->rng->getInt(0, count($okay) - 1)], 0, 3);
        }
        $best = null;
        foreach ($found as $c) {
            // a little noise so equal plays are not always chosen the same way
            $score = $c[3] + $this->rng->getInt(0, 100) / 100 * $this->w['noise'];
            if ($score > ($best[3] ?? 0.1)) {
                $best = [$c[0], $c[1], $c[2], $score];
            }
        }

        return $best === null ? null : [$best[0], $best[1], $best[2]];
    }

    /** @param  list<string>  $keys @return list<string> */
    private function sample(array $keys, int $n): array
    {
        return count($keys) <= $n ? $keys : array_map(fn ($i) => $keys[$i], array_slice($this->rng->pickArrayKeys($keys, $n), 0, $n));
    }

    /** Close every open window on a copy by passing. @return bool whether it closed cleanly */
    private function settle(GameMatch $copy): bool
    {
        for ($guard = 0; $copy->pending !== null && $guard < 8; $guard++) {
            $copy->stage() === 'struggle' ? $copy->concede($copy->reactionResponder()) : $copy->passReaction($copy->reactionResponder());
        }

        return $copy->pending === null;
    }

    /** The Reaction that leaves the table best for $who, if any beats simply passing. @return ?array{0: int, 1: ?Hex, 2: string} */
    private function bestReaction(GameMatch $m, int $who): ?array
    {
        try {
            $pass = clone $m;
            $pass->passReaction($who);
            $this->settle($pass);
            $base = $this->value($pass, $who);
        } catch (RuleViolation) {
            return null;
        }
        $best = null;
        foreach ([...$m->players[$who]->deck->hand, GameMatch::SIGNATURE_REACTION] as $instance) {
            $o = $m->cardOptions($who, $instance);
            if (! $o['playable']) {
                continue;
            }
            foreach ($o['hexes'] === [] ? [null] : array_map(fn (string $k) => Hex::fromKey($k), $o['hexes']) as $hex) {
                $copy = clone $m;
                try {
                    $copy->react($who, $instance, $hex);
                    if (! $this->settle($copy)) {
                        continue;
                    }
                } catch (RuleViolation) {
                    continue;
                }
                $gain = $this->value($copy, $who) - $base + $this->rng->getInt(0, 100) / 100 * $this->w['noise'];
                if ($gain > ($best[3] ?? 0.2)) {
                    $best = [$instance, $hex, $m->cardIdOf($who, $instance), $gain];
                }
            }
        }

        return $best === null ? null : [$best[0], $best[1], $best[2]];
    }

    /**
     * Bid or give up. Energy is spent as before (a modest bid); when the card at stake is worth a lot, a bot that is
     * short of Energy also pitches the cards it will miss least, as long as the swing is worth more than they cost.
     */
    private function struggleMove(GameMatch $m, int $who): void
    {
        $p = $m->players[$who];
        $s = $m->pending['struggle'];
        $key = $who === $s['attacker'] ? 'a' : 'd';
        $credit = $s[$key.'_credit'] ?? 0;
        $next = $m->standingBid() + 1;
        $swing = $this->struggleSwing($m, $who);
        $cap = max((int) $this->w['bid_max'], $swing >= 5 ? (int) floor($swing * 0.6) : 0);
        $roll = $this->rng->getInt(0, 99) < (int) round(100 * $this->w['bid_prob']);
        $energyLeft = $p->energy + $credit;
        if ($next <= $energyLeft && $next <= $cap && $roll) {
            $this->rec($m->bid($who, $next));

            return;
        }
        if ($this->level !== 'easy' && $next > $energyLeft && $swing >= 3 && $next <= $cap + 2) {
            $left = $m->rules->struggleCards - ($s[$key.'_n'] ?? 0);
            $hand = array_values(array_filter($p->deck->hand, fn (int $i) => $m->registry->card($p->deck->definitionId($i))->pitch >= 1));
            $best = null;
            $need = $next - $energyLeft;
            $n = count($hand);
            for ($mask = 1; $mask < (1 << $n); $mask++) {
                $pick = [];
                $got = 0;
                $lost = 0.0;
                for ($b = 0; $b < $n; $b++) {
                    if ($mask & (1 << $b)) {
                        $c = $m->registry->card($p->deck->definitionId($hand[$b]));
                        $pick[] = $hand[$b];
                        $got += $c->pitch;
                        $lost += 1.0 + 0.6 * $c->cost + (($m->cardOptions($who, $hand[$b])['playable'] ?? false) ? 1.0 : 0.0);
                    }
                }
                if (count($pick) > $left || $got < $need) {
                    continue;
                }
                $cost = $lost + 0.3 * ($got - $need);   // overshoot is wasted
                if ($best === null || $cost < $best[0]) {
                    $best = [$cost, $pick];
                }
            }
            // worth it only if winning swings more than the cards cost, and a hard bot wants a clear margin
            if ($best !== null && $swing * ($this->level === 'hard' ? 0.9 : 0.75) > $best[0] + $p->energy * 0.2 && $roll) {
                $this->rec($m->bid($who, $next, $best[1]));
                $this->stats['pitches']++;

                return;
            }
        }
        $this->rec($m->concede($who));
    }

    /** What a struggle is worth to this bot: what winning gives it plus what winning denies the other side (1 Energy = 1). */
    private function struggleSwing(GameMatch $m, int $who): float
    {
        $s = $m->pending['struggle'];
        $card = $m->registry->card($m->pending['card']);
        $value = fn (array $prizes) => array_sum(array_map(fn (array $pz) => match ($pz['type']) {
            'extra_damage', 'reduce_damage', 'gain_energy' => (float) ($pz['amount'] ?? 0),
            'draw' => 1.5 * ($pz['amount'] ?? 0),
            'cancel' => 3.0,
            default => 0.0,
        }, $prizes));
        $mine = $who === $s['attacker'] ? 'attacker_wins' : 'defender_wins';
        $theirs = $who === $s['attacker'] ? 'defender_wins' : 'attacker_wins';

        return $value($card->struggle[$mine] ?? []) + $value($card->struggle[$theirs] ?? []);
    }

    private function respond(GameMatch $m, int $who): bool
    {
        try {
            if ($m->stage() === 'struggle') {
                $this->struggleMove($m, $who);

                return true;
            }
            $p = $m->players[$who];
            $this->pitchForReaction($m, $who);
            if ($choice = $this->bestReaction($m, $who)) {
                [$instance, $hex, $id] = $choice;
                $this->rec($m->react($who, $instance, $hex));
                $this->played[] = $id;

                return true;
            }
            $card = $m->registry->card($m->pending['card']);
            if ($card->contest === ContestClass::Contestable && $m->pending['target_player'] === $who && $p->energy >= 1 && $this->rng->getInt(0, 99) < (int) round(100 * $this->w['contest_prob'])) {
                $this->rec($m->contest($who, 1));

                return true;
            }
            $this->rec($m->passReaction($who));

            return true;
        } catch (RuleViolation) {
            try {
                $this->rec($m->forcePass());

                return true;
            } catch (RuleViolation) {
                return false;
            }
        }
    }
}
