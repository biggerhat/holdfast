<?php

namespace App\Game\Engine;

use App\Game\Board\Board;
use App\Game\Board\MapGenerator;
use App\Game\Board\Maps;
use App\Game\Board\Terrain;
use App\Game\Cards\CardDefinition;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\CardType;
use App\Game\Cards\ContestClass;
use App\Game\Cards\Deck;
use App\Game\Cards\EffectResolver;
use App\Game\Cards\TargetKind;
use App\Game\Contracts\GameEngine;
use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use App\Game\Rules\DefeatResolver;
use App\Game\Rules\RuleSet;
use Random\Randomizer;

/**
 * The authoritative state of one match and the only thing allowed to change it.
 * Every public command validates, mutates and returns the Events it caused;
 * a rejected command throws RuleViolation and changes nothing.
 */
final class GameMatch implements GameEngine
{
    use CoachStatuses;
    use DronesAndSpecials;
    use SponsorEffects;
    use Structures;

    /** @var list<int> player ids in seat order */
    public readonly array $order;

    public int $round = 1;

    public int $activeIndex = 0;

    public Phase $phase = Phase::Play;

    /** Movement spent this turn, against the Champion's Speed. */
    public int $moved = 0;

    /** Extra movement granted by cards this turn, on top of Speed. */
    public int $bonusMovement = 0;

    /** The active player's Gravity Well bonus has been used this turn. */
    public bool $gravityUsed = false;

    /** Extra attack range from cards, for this turn only. */
    public int $bonusRange = 0;

    /** Whether the active Champion has moved at all this turn (for abilities that reward standing still). */
    public bool $hasMoved = false;

    /** One structure may be built per turn. */
    public bool $builtThisTurn = false;

    /** What the active player has done this turn, for the Oracle's forecasts. @var array{cards: int, attacks: int} */
    public array $turn = ['cards' => 0, 'attacks' => 0];

    public ?int $winner = null;

    /**
     * An open response window: a card has been played and the players it affects may answer, one at a time.
     * Nothing else can happen until it closes.
     *
     * 'stage' is 'respond' while the affected players answer, then 'struggle' if the card started a Power Struggle.
     *
     * @var ?array{stage: string, contested: bool, contest_bid: int, struggle: ?array{attacker: int, defender: int, a_bid: int, d_bid: int, turn: int}, source: int, instance: int, card: string, target_player: ?int, target_hex: ?string, responders: list<int>, index: int, damaged: array<int, bool>, mods: array<int, array{reduce: int, cancel: bool, bonus: int}>}
     */
    public ?array $pending = null;

    /** A cheap independent copy to try something out on (the bots look ahead with it). The Randomizer and registry are shared. */
    public function __clone()
    {
        $this->board = clone $this->board;
        foreach ($this->players as $id => $p) {
            $this->players[$id] = clone $p;
        }
    }

    /** @param  array<int, PlayerState>  $players  keyed by player id, in seat order */
    private function __construct(
        public readonly RuleSet $rules,
        public readonly Board $board,
        public array $players,
        public readonly ?CardRegistry $registry = null,
        public readonly Randomizer $rng = new Randomizer,
    ) {
        $this->order = array_keys($players);
    }

    /**
     * @param  list<int>  $playerIds  seat order
     * @param  array<int, ChampionStats>  $stats  by player id; missing players get a Vanguard
     * @param  array<int, Deck>  $decks  by player id, unshuffled; players without one have no cards
     * @param  array<int, Hex>|null  $deployed  where each player chose to start (by player id); $playerIds is then the turn order
     * @param  bool  $orderDrawn  $playerIds is a drawn turn order: say so in the log
     * @return array{0: self, 1: list<Event>}
     */
    public static function start(RuleSet $rules, array $playerIds, array $stats = [], array $decks = [], ?CardRegistry $registry = null, ?Randomizer $rng = null, ?array $deployed = null, bool $orderDrawn = false): array
    {
        $count = count($playerIds);
        $radius = $rules->boardRadiusFor($count);
        [$board, $starts] = self::layoutBoard($rules, $count);

        $players = [];
        foreach ($playerIds as $i => $id) {
            $at = $deployed !== null ? $deployed[$id] : $starts[$i];
            $players[$id] = new PlayerState($id, $stats[$id] ?? ChampionStats::vanguard(), $at, $rules->startingEnergy + ($i > 0 ? $rules->lateSeatEnergy : 0), $decks[$id] ?? new Deck);
            $board->claim($at, $id);
            if ($i > 0 && $rules->lateSeatTiles > 0) {
                $near = array_values(array_filter($at->neighbors(), fn (Hex $n) => $board->grid->contains($n) && $board->isPassable($n) && $board->ownerOf($n) === null && ! in_array($n->key(), array_map(fn ($x) => $x instanceof Hex ? $x->key() : '', $deployed ?? $starts), true)));
                usort($near, fn (Hex $x, Hex $y) => $x->distanceTo(new Hex(0, 0)) <=> $y->distanceTo(new Hex(0, 0)));
                foreach (array_slice($near, 0, $rules->lateSeatTiles) as $n) {
                    $board->claim($n, $id);
                }
            }
        }

        $match = new self($rules, $board, $players, $registry, $rng ?? new Randomizer);
        $events = [new Event('match_started', ['players' => $playerIds, 'radius' => $radius])];
        if ($deployed !== null || $orderDrawn) {
            $events[] = new Event('turn_order', ['players' => $playerIds]);
        }
        foreach ($playerIds as $id) {
            $match->players[$id]->deck->shuffleDraw($match->rng);
            array_push($events, ...$match->drawCards($id, $rules->startingHand));
        }

        return [$match, [...$events, ...$match->beginTurn()]];
    }

    /**
     * The board a match of this many players is played on, terrain and walls laid out, with the default starting hexes.
     * The same rules always give the same board, so players can look at it before they choose where to deploy.
     *
     * @return array{0: Board, 1: list<Hex>}
     */
    public static function layoutBoard(RuleSet $rules, int $count): array
    {
        $radius = $rules->boardRadiusFor($count);
        $layout = Maps::layout($rules->map, $count, $radius, $rules->mapSeed);
        $board = new Board($layout['grid']);
        if ($rules->terrain) {
            Maps::isCustom($rules->map, $count) ? Maps::decorate($board, $layout['starts'], $rules->mapSeed, $rules->map) : MapGenerator::apply($board, $radius);
        }

        return [$board, $layout['starts']];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'rules' => $this->rules->toArray(),
            'board' => $this->board->toArray(),
            'players' => array_map(fn (PlayerState $p) => $p->toArray(), array_values($this->players)),
            'round' => $this->round, 'active' => $this->activeIndex, 'phase' => $this->phase->value,
            'moved' => $this->moved, 'has_moved' => $this->hasMoved, 'built' => $this->builtThisTurn, 'turn' => $this->turn, 'bonus' => $this->bonusMovement, 'gravity_used' => $this->gravityUsed, 'bonus_range' => $this->bonusRange, 'winner' => $this->winner,
            'pending' => $this->pending,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, ?CardRegistry $registry = null, ?Randomizer $rng = null): self
    {
        $rules = RuleSet::fromArray($d['rules']);
        $players = [];
        foreach ($d['players'] as $p) {
            $players[$p['id']] = PlayerState::fromArray($p);
        }
        $radius = $rules->boardRadiusFor(count($players));
        $m = new self($rules, Board::fromArray(HexGrid::fromKeys(array_map('strval', array_keys($d['board']['owners']))), $d['board']), $players, $registry, $rng ?? new Randomizer);
        $m->round = $d['round'];
        $m->activeIndex = $d['active'];
        $m->phase = Phase::tryFrom($d['phase']) ?? Phase::Play;   // games saved with the old Move phase carry on in Play
        $m->moved = $d['moved'];
        $m->hasMoved = $d['has_moved'] ?? $d['moved'] > 0;
        $m->builtThisTurn = $d['built'] ?? false;
        $m->turn = $d['turn'] ?? ['cards' => 0, 'attacks' => 0];
        $m->bonusMovement = $d['bonus'];
        $m->gravityUsed = $d['gravity_used'] ?? false;
        $m->bonusRange = $d['bonus_range'] ?? 0;
        $m->winner = $d['winner'];
        $m->pending = isset($d['pending']) ? self::normalisePending($d['pending']) : null;

        return $m;
    }

    /** JSON turns integer keys into strings; put them back. */
    private static function normalisePending(array $p): array
    {
        $ints = fn (array $a) => array_combine(array_map('intval', array_keys($a)), array_values($a));
        $p['damaged'] = $ints($p['damaged']);
        $p['mods'] = $ints($p['mods']);
        $p['responders'] = array_map('intval', $p['responders']);

        return $p;
    }

    public function activePlayerId(): int
    {
        return $this->order[$this->activeIndex];
    }

    public function isFinished(): bool
    {
        return $this->winner !== null;
    }

    /** Players take turns in turn, so the awaited seat tells the turns apart. */
    public function turnNumber(): int
    {
        return 0;
    }

    public function isAnswering(): bool
    {
        return $this->pending !== null;
    }

    public function winnerSeat(): ?int
    {
        return $this->winner;
    }

    /** The open window's responder if there is one, otherwise whoever's turn it is. */
    public function awaitedSeat(): int
    {
        return $this->pending !== null ? $this->reactionResponder() : $this->activePlayerId();
    }

    public function forceAdvance(): array
    {
        return $this->pending !== null ? $this->forcePass() : $this->endTurn($this->activePlayerId());
    }

    /**
     * Apply one action as sent by the client (or a bot): the single door into the rules for the server.
     *
     * @param  array<string, mixed>  $a
     * @return list<Event>
     */
    public function act(int $player, array $a): array
    {
        return match ($a['type']) {
            'react' => $this->react($player, (int) $a['instance'], isset($a['target_hex']) ? Hex::fromKey($a['target_hex']) : null),
            'pass_reaction' => $this->passReaction($player),
            'contest' => $this->contest($player, (int) $a['bid'], (array) ($a['pitch'] ?? [])),
            'bid' => $this->bid($player, (int) $a['bid'], (array) ($a['pitch'] ?? [])),
            'concede' => $this->concede($player),
            'skip_response' => $this->forcePass(),
            'move' => $this->move($player, array_map(Hex::fromKey(...), $a['path'])),
            'deploy_drone' => $this->deployDrone($player, Hex::fromKey($a['hex'])),
            'move_drone' => $this->moveDrone($player, Hex::fromKey($a['from']), Hex::fromKey($a['hex'])),
            'respawn' => $this->respawn($player, Hex::fromKey($a['hex']), array_map(Hex::fromKey(...), $a['lose'] ?? [])),
            'build' => $this->buildStructure($player, (string) $a['kind'], Hex::fromKey($a['hex']), isset($a['toward']) ? Hex::fromKey($a['toward']) : null),
            'take_structure' => $this->takeStructure($player, Hex::fromKey($a['hex']), (string) $a['mode']),
            'end_turn' => $this->endTurn($player),
            'charge' => $this->charge($player, (int) $a['instance'], (int) $a['amount']),
            'pitch' => $this->pitch($player, (int) $a['instance']),
            'cash_in' => $this->cashIn($player, (int) $a['instance']),
            'play_card' => $this->playCard($player, (int) $a['instance'], new CardTarget(
                isset($a['target_player']) ? (int) $a['target_player'] : null,
                isset($a['target_hex']) ? Hex::fromKey($a['target_hex']) : null,
                isset($a['target_item']) ? (int) $a['target_item'] : null,
            )),
            default => throw new RuleViolation('Unknown action.'),
        };
    }

    public function remainingMovement(int $player): int
    {
        return max(0, $this->speedOf($player) + $this->bonusMovement - $this->moved);
    }

    /**
     * Hexes the player's Champion could still step to right now (cost 1 each, never through an occupied hex).
     *
     * @return list<Hex>
     */
    public function reachableHexes(int $player): array
    {
        $p = $this->players[$player];
        $blocked = $this->isFinished() || $player !== $this->activePlayerId() || $p->hex === null || $p->skipMoveThisTurn || $this->phase === Phase::Respawn;
        if ($blocked || $this->remainingMovement($player) <= 0) {
            return [];
        }
        $flies = $this->hasPerk($player, 'flight');
        $keys = $this->board->grid->reachable(
            $p->hex,
            $this->remainingMovement($player),
            fn (Hex $h) => $this->championAt($h) === null && $this->board->isPassable($h),
            fn (Hex $h, Hex $from) => $this->stepCost($player, $h, $from),
            fn (Hex $from, Hex $to) => $flies || ! $this->board->hasWall($from, $to),
        );

        return array_map(Hex::fromKey(...), array_keys($keys));
    }

    /**
     * Whether a card in hand can be played right now, and if so on what. For the UI: it never changes anything.
     *
     * @return array{playable: bool, reason: ?string, players: list<int>, hexes: list<string>, drones: list<string>}
     */
    public function cardOptions(int $player, int $instance): array
    {
        $none = fn (string $why) => ['playable' => false, 'reason' => $why, 'players' => [], 'hexes' => [], 'drones' => []];
        $p = $this->players[$player] ?? null;
        $cardId = $p === null || $this->registry === null ? null : $this->cardIdOf($player, $instance);
        if ($cardId === null) {
            return $none('Not in your hand.');
        }
        $card = $this->registry->card($cardId);
        if ($why = $this->signatureBlocker($player, $instance)) {
            return $none($why);
        }
        if ($this->isFinished()) {
            return $none('The match is over.');
        }
        if ($this->pending !== null) {
            if ($this->stage() === 'struggle') {
                return $none('A Power Struggle is under way.');
            }
            if ($player !== $this->reactionResponder()) {
                return $none('Waiting for a response.');
            }
            if ($why = $this->reactionBlocker($player, $instance)) {
                return $none($why);
            }

            return ['playable' => true, 'reason' => null, 'drones' => [], 'players' => [], 'hexes' => $this->hasEffect($card, 'retreat') ? array_map(fn (Hex $h) => $h->key(), $this->retreatHexes($player)) : []];
        }
        if ($player !== $this->activePlayerId()) {
            return $none('Not your turn.');
        }
        if ($this->phase !== Phase::Play) {
            return $none($this->phase === Phase::Respawn ? 'Place your Champion first.' : 'You cannot do that right now.');
        }
        if ($card->type === CardType::Reaction) {
            return $none('A Reaction is played in answer to another player\'s card.');
        }
        if ($card->subtype !== null && ! in_array($card->subtype, ['consumable', 'trap', 'equipment'], true)) {
            return $none('This kind of Item cannot be played yet.');
        }
        if ($card->cost > $p->energy) {
            return $none('Not enough Energy.');
        }
        if ($card->subtype === 'equipment' && $this->slotsUsed($player) >= $this->slotCapacity($player)) {
            return $none('All your equipment slots are full.');
        }

        $players = [];
        $hexes = [];
        $drones = [];
        if ($card->target === TargetKind::Enemy) {
            foreach ($this->players as $id => $other) {
                if ($this->targetIsLegal($player, $card, new CardTarget(player: $id, item: ($this->hasEffect($card, 'destroy_equipment') || $this->hasEffect($card, 'steal_equipment')) ? ($other->equipment[0]['instance'] ?? null) : null))) {
                    $players[] = $id;
                }
            }
            $drones = [];
            foreach ($this->players as $id => $other) {
                foreach ($id === $player || $this->areAllies($player, $id) ? [] : $other->drones as $key) {
                    if ($this->targetIsLegal($player, $card, new CardTarget(hex: Hex::fromKey($key)))) {
                        $drones[] = $key;
                    }
                }
            }
            if ($players === [] && $drones === []) {
                return $none('No enemy in range.');
            }
        } elseif ($card->target === TargetKind::Tile) {
            foreach ($this->board->grid->cells() as $hex) {
                if ($this->targetIsLegal($player, $card, new CardTarget(hex: $hex))) {
                    $hexes[] = $hex->key();
                }
            }
            if ($hexes === []) {
                return $none('No legal tile in range.');
            }
        }

        return ['playable' => true, 'reason' => null, 'players' => $players, 'hexes' => $hexes, 'drones' => $drones];
    }

    private function targetIsLegal(int $player, CardDefinition $card, CardTarget $target): bool
    {
        try {
            $this->assertValidTarget($player, $card->target, $card->range, $target, $card->effects, $card);

            return true;
        } catch (RuleViolation) {
            return false;
        }
    }

    /**
     * Move the active Champion along $path (the hexes entered, not the one it starts on).
     * Each tile entered is claimed. Movement can be split across calls within one turn.
     *
     * @param  list<Hex>  $path
     * @return list<Event>
     */
    public function move(int $player, array $path): array
    {
        $this->assertActive($player);
        $p = $this->players[$player];
        if ($this->phase === Phase::Respawn) {
            throw new RuleViolation("You cannot do that during the {$this->phase->value} phase.");
        }
        if ($p->skipMoveThisTurn) {
            throw new RuleViolation('Your Champion cannot move this turn.');
        }
        if ($path === []) {
            throw new RuleViolation('Choose at least one hex to move to.');
        }
        $from = $p->hex;
        $previous = $from;
        $seen = [$from->key() => true];
        $cost = 0;
        foreach ($path as $step) {
            if (! $this->board->grid->contains($step)) {
                throw new RuleViolation('That hex is off the board.');
            }
            if ($previous->distanceTo($step) !== 1) {
                throw new RuleViolation('Each step must be to an adjacent hex.');
            }
            if (isset($seen[$step->key()])) {
                throw new RuleViolation('A path cannot cross itself.');
            }
            if (! $this->hasPerk($player, 'flight') && $this->board->hasWall($previous, $step)) {
                throw new RuleViolation('A wall blocks that step.');
            }
            if (! $this->board->isPassable($step)) {
                throw new RuleViolation('That terrain cannot be entered.');
            }
            if ($this->championAt($step) !== null) {
                throw new RuleViolation('That hex is occupied.');
            }
            $cost += $this->stepCost($player, $step, $previous);
            $seen[$step->key()] = true;
            $previous = $step;
        }

        if ($cost > $this->remainingMovement($player)) {
            throw new RuleViolation('That is further than your Champion can move.');
        }

        $events = [];
        $taken = [];
        $this->hasMoved = true;
        foreach ($path as $step) {
            $taken[] = $step;
            $this->moved += $this->stepCost($player, $step, $p->hex);
            $p->hex = $step;
            $before = $this->board->ownerOf($step);
            if ($this->board->claim($step, $player) && $before !== $player) {
                $events[] = new Event('tile_claimed', ['hex' => $step->key(), 'owner' => $player, 'previous_owner' => $before]);
            }
            if ($this->board->terrainAt($step) === Terrain::EnergyWell) {
                $this->board->setTerrain($step, Terrain::Plain);
                $gained = $this->gainEnergy($player, $this->rules->wellEnergy);
                $events[] = new Event('energy_well_tapped', ['player' => $player, 'hex' => $step->key(), 'amount' => $gained]);
            }

            [$trapEvents, $halted] = $this->springTrap($player, $step, true);
            array_push($events, ...$trapEvents);
            if ($halted) {
                break;
            }
        }

        return [new Event('champion_moved', ['player' => $player, 'from' => $from->key(), 'path' => array_map(fn (Hex $h) => $h->key(), $taken)]), ...$events];
    }

    /**
     * Somebody else's hidden trap on this hex goes off, and is gone. A snare ends the Champion's own movement for the turn;
     * a mine hurts. Returns the events and whether the Champion must stop here.
     *
     * @return array{0: list<Event>, 1: bool}
     */
    private function springTrap(int $player, Hex $step, bool $ownMove): array
    {
        $p = $this->players[$player];
        $trap = $this->board->trapAt($step);
        if ($trap === null || $trap['owner'] === $player || $this->areAllies($trap['owner'], $player)) {
            return [[], false];
        }
        $this->board->removeTrap($step);
        $events = [new Event('trap_triggered', ['hex' => $step->key(), 'owner' => $trap['owner'], 'kind' => $trap['kind'], 'victim' => $player])];
        if ($trap['kind'] === 'mine') {
            array_push($events, ...$this->dealDamage($player, $this->rules->mineDamage, $trap['owner']));
        } elseif ($ownMove) {
            $this->moved = max($this->moved, $this->speedOf($player) + $this->bonusMovement);
        }

        // a snare holds the Champion where it stands; a mine only does if it was fatal
        return [$events, $trap['kind'] === 'snare' || $this->isFinished() || ! $p->isAlive()];
    }

    /**
     * Gravity: drag $victim toward ($mode 'pull') or away from ($mode 'push') $source, up to $amount hexes in a straight line.
     * A pull stops next to the source. A push that hits a mountain, the edge, or another Champion stops there and hurts.
     * Nothing is claimed along the way, but hidden traps still go off.
     *
     * @return list<Event>
     */
    public function forceMove(int $source, int $victim, string $mode, int $amount): array
    {
        $v = $this->players[$victim] ?? null;
        $s = $this->players[$source] ?? null;
        if ($v === null || $s === null || $v->hex === null || $s->hex === null || ! $v->isAlive()) {
            return [];
        }
        if ($this->hasPerk($victim, 'immovable')) {
            return [new Event('champion_braced', ['player' => $victim, 'source' => $source])];
        }
        $from = $v->hex;
        $victimStart = $v->hex;
        $path = [];
        $events = [];
        $collided = false;
        for ($i = 0; $i < $amount; $i++) {
            $distance = $v->hex->distanceTo($s->hex);
            if ($mode === 'pull' && $distance <= 1) {
                break;
            }
            $wanted = $mode === 'pull' ? $distance - 1 : $distance + 1;
            // the way a straight line from the caster through the victim runs: the neighbour closest to it
            $ways = array_values(array_filter($this->board->grid->neighbors($v->hex), fn (Hex $h) => $h->distanceTo($s->hex) === $wanted));
            usort($ways, fn (Hex $x, Hex $y) => $this->offLine($s->hex, $victimStart, $x) <=> $this->offLine($s->hex, $victimStart, $y));
            $best = $ways[0] ?? null;
            $free = $best !== null && $this->championAt($best) === null && $this->board->isPassable($best) && ! $this->board->hasWall($v->hex, $best) ? [$best] : [];
            if ($free === [] && $best !== null && ($droneOwner = $this->droneAt($best)) !== null && $this->championAt($best) === $droneOwner && ! ($this->players[$droneOwner]->hex?->equals($best))) {
                array_push($events, ...$this->destroyDrone($droneOwner, $best, $source));   // shoved into a drone: it is crushed, and it still stops you
            }
            if ($free === []) {
                $collided = $mode === 'push';   // a pull that cannot go on just stops
                break;
            }
            $step = $free[0];
            $v->hex = $step;
            $path[] = $step->key();
            [$trapEvents, $halted] = $this->springTrap($victim, $step, false);
            array_push($events, ...$trapEvents);
            if ($halted) {
                break;
            }
        }
        if ($path !== []) {
            array_unshift($events, new Event('champion_forced', ['player' => $victim, 'source' => $source, 'mode' => $mode, 'from' => $from->key(), 'path' => $path]));
            // Undertow: the victim's own tiles that it was dragged off and across are given up
            if ($this->hasPerk($source, 'undertow')) {
                foreach ([$from->key(), ...$path] as $key) {
                    $hex = Hex::fromKey($key);
                    if ($this->board->ownerOf($hex) === $victim && ! $this->isProtected($hex, $source)) {
                        $this->board->neutralize($hex);
                        $events[] = new Event('tile_changed', ['hex' => $key, 'owner' => null, 'previous_owner' => $victim]);
                    }
                }
            }
            // Gravity Well: moving someone with gravity lets the caster move 1 more hex, once a turn
            if ($this->hasPerk($source, 'gravity_well') && ! $this->gravityUsed && $source === $this->activePlayerId()) {
                $this->gravityUsed = true;
                $this->bonusMovement += 1;
                $events[] = new Event('movement_added', ['player' => $source, 'amount' => 1]);
            }
        }
        if ($collided && $v->isAlive() && ! $this->isFinished()) {
            $events[] = new Event('collision', ['player' => $victim, 'damage' => $this->rules->collisionDamage]);
            array_push($events, ...$this->dealDamage($victim, $this->rules->collisionDamage, $source));
        }

        return $events;
    }

    /** How far a hex lies from the straight line through two others (in board space), for choosing a push or pull's path. */
    private function offLine(Hex $a, Hex $b, Hex $h): float
    {
        $pt = fn (Hex $x) => [1.5 * $x->q, sqrt(3) * ($x->r + $x->q / 2)];
        [$ax, $ay] = $pt($a);
        [$bx, $by] = $pt($b);
        [$hx, $hy] = $pt($h);
        $len = hypot($bx - $ax, $by - $ay) ?: 1.0;

        return abs(($bx - $ax) * ($ay - $hy) - ($ax - $hx) * ($by - $ay)) / $len;
    }

    /** Two Champions trade places. No tiles change hands and no traps go off. @return list<Event> */
    public function swapPlaces(int $a, int $b): array
    {
        $x = $this->players[$a] ?? null;
        $y = $this->players[$b] ?? null;
        if ($x === null || $y === null || $x->hex === null || $y->hex === null || $this->hasPerk($a, 'immovable') || $this->hasPerk($b, 'immovable')) {
            return [];
        }
        [$x->hex, $y->hex] = [$y->hex, $x->hex];

        return [new Event('champions_swapped', ['a' => $a, 'b' => $b, 'a_hex' => $x->hex->key(), 'b_hex' => $y->hex->key()])];
    }

    /**
     * Place a defeated Champion on an owned, unoccupied tile at the start of its turn.
     * Coming back costs tiles, more each time: $lose names which of its other tiles it gives up (they go neutral).
     *
     * @param  list<Hex>  $lose
     * @return list<Event>
     */
    public function respawn(int $player, Hex $hex, array $lose = []): array
    {
        $this->assertActive($player, Phase::Respawn);
        $options = $this->respawnOptions($player);
        if (! in_array($hex->key(), array_map(fn (Hex $h) => $h->key(), $options), true)) {
            throw new RuleViolation('Your Champion can only return to a tile you own that nobody is standing on.');
        }

        $owed = $this->respawnTileCost($player);
        $keys = array_map(fn (Hex $h) => $h->key(), $lose);
        if (count($keys) !== $owed || count(array_unique($keys)) !== $owed) {
            throw new RuleViolation($owed === 0 ? 'Coming back costs you no tiles.' : "Choose {$owed} of your other tiles to give up.");
        }
        foreach ($lose as $tile) {
            if (! $this->board->grid->contains($tile) || $this->board->ownerOf($tile) !== $player || $tile->equals($hex)) {
                throw new RuleViolation('You can only give up your own tiles, other than the one you return to.');
            }
        }

        $p = $this->players[$player];
        $events = [];
        foreach ($lose as $tile) {
            $this->board->neutralize($tile);
            $events[] = new Event('tile_changed', ['hex' => $tile->key(), 'owner' => null]);
        }
        $p->hex = $hex;
        $p->health = $this->rules->respawnHealth($p->stats->health, $p->deaths);
        // back on its feet, not at a run: the turn's movement is capped (a negative bonus; cards can still add to it)
        $this->bonusMovement = $this->rules->respawnSpeedPct >= 100 ? 0 : -($this->speedOf($player) - ($this->rules->respawnSpeedPct <= 0 ? 0 : max(1, (int) ceil($this->speedOf($player) * $this->rules->respawnSpeedPct / 100))));
        $this->phase = Phase::Play;

        return [
            ...$events,
            new Event('champion_respawned', ['player' => $player, 'hex' => $hex->key(), 'health' => $p->health, 'tiles_lost' => count($lose)]),
            new Event('phase_changed', ['phase' => $this->phase->value]),
        ];
    }

    /** How many tiles coming back costs: one batch per fall so far, but never the last tile it owns. */
    public function respawnTileCost(int $player): int
    {
        $owned = $this->board->countOwnedBy($player);

        return max(0, min($this->players[$player]->deaths * $this->rules->tilesLostPerDeath, $owned - 1));
    }

    /** @return list<Hex> */
    public function respawnOptions(int $player): array
    {
        $occupied = [];
        foreach ($this->players as $other) {
            if ($other->hex !== null) {
                $occupied[] = $other->hex;
            }
        }

        return (new DefeatResolver($this->rules))->respawnOptions($this->board, $player, $this->players[$player]->startHex, $occupied);
    }

    /**
     * End the active player's turn: check victory, then start the next player's.
     *
     * @return list<Event>
     */
    public function endTurn(int $player): array
    {
        $this->assertActive($player);
        if ($this->phase === Phase::Respawn) {
            throw new RuleViolation('Place your Champion before ending your turn.');
        }

        return $this->finishTurn();
    }

    /**
     * Damage a Champion. Defeat runs the defeat rule; the effect on the board and the player is applied here.
     * This is what cards and terrain will call.
     *
     * @return list<Event>
     */
    public function dealDamage(int $target, int $amount, ?int $source = null, bool $killerTakesTile = true, bool $endsTurn = true): array
    {
        $p = $this->players[$target];
        if (! $p->isAlive()) {
            throw new RuleViolation('That Champion is not on the board.');
        }
        if ($amount < 0) {
            throw new RuleViolation('Damage cannot be negative.');
        }

        $p->health = max(0, $p->health - $amount);
        $events = [new Event('damage_dealt', ['target' => $target, 'amount' => $amount, 'source' => $source, 'health' => $p->health])];
        if ($source !== null && $source !== $target && $amount > 0) {
            if ($p->bounty > 0) {
                $gained = $this->gainEnergy($source, $p->bounty);
                $events[] = new Event('bounty_claimed', ['player' => $source, 'target' => $target, 'amount' => $gained]);
                $p->bounty = 0;
            }
            array_push($events, ...$this->payouts($source, 'big_hit', $amount));
        }
        if ($p->health > 0) {
            return $events;
        }

        $fellOn = $p->hex;
        $outcome = (new DefeatResolver($this->rules))->resolve($this->board, $target, $fellOn, $source, $killerTakesTile);
        $p->hex = null;
        $p->deaths++;
        $outOfLives = ($this->rules->maxDeaths > 0 && $p->deaths >= $this->rules->maxDeaths)
            || ($this->rules->respawnNeedsTiles && $this->board->countOwnedBy($target) <= $p->deaths * $this->rules->tilesLostPerDeath);
        if ($this->hasPerk($target, 'afterimage')) {
            // the Revenant leaves a hidden mine where it fell
            $this->board->placeTrap($fellOn, $target, 'mine');
            $events[] = new Event('trap_placed', ['player' => $target, 'hex' => $fellOn->key(), 'kind' => 'mine'], only: $target);
        }
        $events[] = new Event('champion_defeated', [
            'player' => $target, 'hex' => $fellOn->key(), 'killer' => $source,
            'tile_owner' => $outcome->tileNowOwnedBy, 'killer_rewarded' => $outcome->killerRewarded,
        ]);

        if ($outcome->eliminated || $outOfLives) {
            $p->eliminated = true;
            $events[] = new Event('player_eliminated', ['player' => $target]);
        }
        // A Champion that falls on its own turn (a mine, say) has no turn left to play.
        if ($endsTurn && $target === $this->activePlayerId() && ! $this->isFinished() && $this->pending === null) {
            $events = [...$events, ...$this->finishTurn()];
        }

        return $events;
    }

    /**
     * Discard a card from your hand for the Energy printed on it: on your own turn, or when asked to answer a card.
     *
     * @return list<Event>
     */
    public function pitch(int $player, int $instance): array
    {
        if ($this->isFinished()) {
            throw new RuleViolation('The match is over.');
        }
        $p = $this->players[$player] ?? throw new RuleViolation('You are not in this match.');
        if ($this->pitchesLeft($player) < 1) {
            throw new RuleViolation(match (true) {
                $player === $this->activePlayerId() && $this->phase === Phase::Respawn => 'Place your Champion first.',
                $player === $this->activePlayerId() && $this->pending !== null => 'Answer the open card first.',
                $player === $this->activePlayerId() => 'You have already pitched this turn.',
                $this->pending === null || $this->reactionResponder() !== $player => 'You can only pitch on your own turn, or when you are asked to answer a card.',
                default => 'You have already pitched during this turn.',
            });
        }
        if (! $p->deck->inHand($instance)) {
            throw new RuleViolation('That card is not in your hand.');
        }
        $card = $this->registry->card($p->deck->definitionId($instance));
        if ($card->pitch < 1) {
            throw new RuleViolation("{$card->name} cannot be pitched.");
        }
        $p->deck->discardFromHand($instance);
        $player === $this->activePlayerId() ? $p->pitched++ : $p->pitchedOffTurn++;
        $gained = $this->gainEnergy($player, $card->pitch);

        return [new Event('card_pitched', ['player' => $player, 'instance' => $instance, 'card' => $card->id, 'gained' => $gained])];
    }

    /**
     * How many more cards this player may pitch right now: on their own turn with nothing open, or, when they are
     * asked to answer an opponent's card (and so may want the Energy for a Reaction), a limited number each opponent turn.
     */
    public function pitchesLeft(int $player): int
    {
        if ($this->isFinished() || ! isset($this->players[$player])) {
            return 0;
        }
        $p = $this->players[$player];
        if ($player === $this->activePlayerId()) {
            return $this->phase === Phase::Respawn || $this->pending !== null ? 0 : max(0, $this->rules->pitchesPerTurn + $p->bonusPitch - $p->pitched);
        }

        return $this->stage() === 'respond' && $this->reactionResponder() === $player ? max(0, $this->rules->pitchesPerOpponentTurn - $p->pitchedOffTurn) : 0;
    }

    /** Signature cards live on the Champion sheet, not in the deck: they use these fixed instance ids. */
    public const SIGNATURE_ACTION = -1;

    public const SIGNATURE_REACTION = -2;

    /** The card id behind a hand card or signature slot for this player, or null if there is no such card to play. */
    public function cardIdOf(int $player, int $instance): ?string
    {
        $p = $this->players[$player];
        if ($instance === self::SIGNATURE_ACTION) {
            return $p->stats->signatureAction;
        }
        if ($instance === self::SIGNATURE_REACTION) {
            return $p->stats->signatureReaction;
        }

        return $p->deck->inHand($instance) ? $p->deck->definitionId($instance) : null;
    }

    /** Signature cards are limited: the Action once a turn, the Reaction once during each opponent's turn. */
    private function signatureBlocker(int $player, int $instance): ?string
    {
        $p = $this->players[$player];
        if ($instance === self::SIGNATURE_ACTION && $p->sigActionUsed) {
            return 'Already used this turn.';
        }
        if ($instance === self::SIGNATURE_REACTION && $p->sigReactionUsed) {
            return 'Already used during this turn.';
        }
        if ($instance === self::SIGNATURE_REACTION && $this->rules->signatureReactionCooldown < 0) {
            return 'Signature Reactions are not in play.';
        }
        if ($instance === self::SIGNATURE_REACTION && $p->sigReactionRest > 0) {
            return 'Still recovering.';
        }

        return null;
    }

    /** What entering a tile costs this Champion: forest slows everyone but a Champion with Light Step or Roots. */
    private function stepCost(int $player, Hex $hex, ?Hex $from = null): int
    {
        $terrain = $this->board->terrainAt($hex);
        $owner = $this->board->ownerOf($hex);
        $cost = $terrain === Terrain::Forest && ($this->hasPerk($player, 'light_step') || $this->hasPerk($player, 'roots')) ? 1 : $terrain->moveCost();
        // flight: crossing a wall in the air costs one more
        if ($from !== null && $this->hasPerk($player, 'flight') && $this->board->hasWall($from, $hex)) {
            $cost++;
        }

        return $cost;
    }

    public function hasPerk(int $player, string $perk): bool
    {
        return in_array($perk, $this->players[$player]->stats->perks, true);
    }

    /** Can an effect played by $actor change this tile? A Champion with the Fortified perk protects its own tiles within 1. */
    public function isProtected(Hex $tile, int $actor): bool
    {
        $owner = $this->board->ownerOf($tile);
        if ($owner === null || $owner === $actor || ! $this->hasPerk($owner, 'fortified')) {
            return false;
        }
        $at = $this->players[$owner]->hex;

        return $at !== null && $at->distanceTo($tile) <= 1;
    }

    /** The total of one stat bonus (speed, range, hand_size, armor) from the equipment a player has in play. */
    public function passive(int $player, string $stat): int
    {
        $total = 0;
        foreach ($this->players[$player]->stats->passives as $p) {
            $total += $p['stat'] === $stat ? $p['amount'] : 0;
        }
        if ($this->players[$player]->veteran) {
            foreach ($this->players[$player]->stats->veteran['stats'] ?? [] as $p) {
                $total += $p['stat'] === $stat ? $p['amount'] : 0;
            }
        }
        foreach ($this->players[$player]->equipment as $item) {
            foreach ($this->registry?->card($item['card'])->equipment['passive'] ?? [] as $p) {
                $total += $p['stat'] === $stat ? $p['amount'] : 0;
            }
        }

        return $total;
    }

    /** Energy a player gains at the start of each turn from the steady sources (the turn's base, income, Depots, the Reactor Core), for display: what `beginTurn` pays out. */
    public function energyIncomeOf(int $player): int
    {
        $core = 0;
        foreach ($this->board->tilesOf(Terrain::ReactorCore) as $tile) {
            $core += $this->board->ownerOf($tile) === $player ? $this->rules->reactorEnergy : 0;
        }

        return $this->rules->energyPerTurn + $this->passive($player, 'income') + $this->depotIncome($player) + $core;
    }

    public function speedOf(int $player): int
    {
        return $this->players[$player]->stats->speed + $this->passive($player, 'speed');
    }

    /** Attack range now. $situational false leaves out bonuses that depend on what happened this turn (for display). */
    public function rangeOf(int $player, bool $situational = true): int
    {
        $steady = $situational && $this->hasPerk($player, 'steady_aim') && $player === $this->activePlayerId() && ! $this->hasMoved ? 1 : 0; // putting the move off gives up the steady hands

        $extra = $player === $this->activePlayerId() ? $this->bonusRange : 0;

        $siege = $situational && $this->hasPerk($player, 'siege') && $player === $this->activePlayerId() && ! $this->hasMoved ? 1 : 0;

        return $this->players[$player]->stats->range + $this->passive($player, 'range') + $steady + $siege + $extra + $this->towerRange($player);
    }

    /** Damage taken from each hit is reduced by this much. */
    public function armorOf(int $player): int
    {
        return $this->passive($player, 'armor') + ($this->dugIn($player) ? 1 : 0);
    }

    /** A Siege Frame that has not moved this turn (or ended its last turn without moving) is dug in. */
    public function dugIn(int $player): bool
    {
        return $this->hasPerk($player, 'siege') && ($player === $this->activePlayerId() ? ! $this->hasMoved : $this->players[$player]->dugIn);
    }

    /** The equipment entry with this card instance, or null. @return ?array{instance: int, card: string, charge: int} */
    public function equipmentOf(int $player, int $instance): ?array
    {
        foreach ($this->players[$player]->equipment as $item) {
            if ($item['instance'] === $instance) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Put Energy into a piece of equipment you have in play: one charge per Energy, as much as you can pay for.
     *
     * @return list<Event>
     */
    public function charge(int $player, int $instance, int $amount): array
    {
        $this->assertActive($player, Phase::Play);
        $this->assertNoWindow();
        if ($this->equipmentOf($player, $instance) === null) {
            throw new RuleViolation('You have no such equipment in play.');
        }
        if ($amount < 1) {
            throw new RuleViolation('Charge it with at least 1 Energy.');
        }
        $this->spendEnergy($player, $amount);
        foreach ($this->players[$player]->equipment as &$item) {
            if ($item['instance'] === $instance) {
                $item['charge'] += $amount;
                $total = $item['charge'];
            }
        }
        unset($item);

        return [new Event('equipment_charged', ['player' => $player, 'instance' => $instance, 'amount' => $amount, 'charge' => $total])];
    }

    /**
     * Spend an item's charge for its cash-in effect.
     *
     * @return list<Event>
     */
    public function cashIn(int $player, int $instance): array
    {
        $this->assertActive($player, Phase::Play);
        $this->assertNoWindow();
        $item = $this->equipmentOf($player, $instance) ?? throw new RuleViolation('You have no such equipment in play.');
        $def = $this->registry->card($item['card']);
        $cash = $def->equipment['cash_in'] ?? throw new RuleViolation("{$def->name} has nothing to cash in.");
        if ($item['charge'] < $cash['cost']) {
            throw new RuleViolation("{$def->name} needs {$cash['cost']} charge (it has {$item['charge']}).");
        }
        if ($item['cashed'] ?? false) {
            throw new RuleViolation("{$def->name} has already been cashed in this turn.");
        }
        foreach ($this->players[$player]->equipment as &$e) {
            if ($e['instance'] === $instance) {
                $e['charge'] -= $cash['cost'];
                $e['cashed'] = true;
            }
        }
        unset($e);
        $events = [new Event('equipment_cashed_in', ['player' => $player, 'instance' => $instance, 'card' => $item['card'], 'spent' => $cash['cost'], 'consumed' => $cash['consume']])];
        if ($cash['consume']) {
            array_push($events, ...$this->removeEquipment($player, $instance, 'used up'));
        }

        return [...$events, ...(new EffectResolver)->applyEffects($this, $player, $cash['effects'], new CardTarget)];
    }

    /** @return list<Event> */
    public function destroyEquipment(int $player, int $instance): array
    {
        if ($this->equipmentOf($player, $instance) === null) {
            throw new RuleViolation('They have no such equipment in play.');
        }

        return $this->removeEquipment($player, $instance, 'destroyed');
    }

    /** @return list<Event> */
    private function removeEquipment(int $player, int $instance, string $why): array
    {
        $p = $this->players[$player];
        $card = $this->equipmentOf($player, $instance)['card'];
        $stolen = $this->equipmentOf($player, $instance)['stolen'] ?? false;
        $p->equipment = array_values(array_filter($p->equipment, fn ($e) => $e['instance'] !== $instance));
        if (! $stolen) {
            $p->deck->discardInPlay($instance);
        }

        return [new Event('equipment_removed', ['player' => $player, 'instance' => $instance, 'card' => $card, 'why' => $why])];
    }

    private function assertNoWindow(): void
    {
        if ($this->pending !== null) {
            throw new RuleViolation('Answer the open card first.');
        }
    }

    /** Cards a player draws up to at the start of their turn. */
    public function maxHandSize(int $player): int
    {
        return max(0, $this->rules->maxHandSize + $this->players[$player]->handSizeBonus + $this->passive($player, 'hand_size') - $this->players[$player]->handCut);
    }

    /** @return list<Event> The player may look at an enemy's hand until their next turn begins. */
    public function revealHand(int $viewer, int $victim): array
    {
        if (! in_array($victim, $this->players[$viewer]->spy, true)) {
            $this->players[$viewer]->spy[] = $victim;
        }

        return [new Event('hand_revealed', ['player' => $viewer, 'target' => $victim])];
    }

    /** @return list<Event> */
    public function extraPitch(int $player, int $amount): array
    {
        $this->players[$player]->bonusPitch += $amount;

        return [new Event('pitch_added', ['player' => $player, 'amount' => $amount])];
    }

    /** @return list<Event> Discard the whole hand and draw that many cards again, plus $extra. */
    public function refreshHand(int $player, int $extra): array
    {
        $deck = $this->players[$player]->deck;
        $count = count($deck->hand) - ($this->resolving !== null && in_array($this->resolving, $deck->hand, true) ? 1 : 0);
        foreach ($deck->hand as $instance) {
            if ($instance !== $this->resolving) {
                $deck->discardFromHand($instance);
            }
        }

        return [new Event('hand_refreshed', ['player' => $player, 'count' => $count]), ...$this->drawCards($player, $count + $extra)];
    }

    /** @return list<Event> Take the first card of a type from the draw pile into the hand, wherever it lies. */
    public function tutorCard(int $player, string $type, int $count): array
    {
        $p = $this->players[$player];
        $deck = $p->deck;
        $found = [];
        foreach ($deck->draw as $i => $instance) {
            if ($this->registry->card($deck->definitionId($instance))->type->value === $type) {
                $found[] = $instance;
                unset($deck->draw[$i]);
                if (count($found) >= $count) {
                    break;
                }
            }
        }
        if ($found === []) {
            return [];
        }
        $deck->draw = array_values($deck->draw);
        array_push($deck->hand, ...$found);
        $p->peek = 0;

        return [
            new Event('cards_found', ['player' => $player, 'count' => count($found), 'type' => $type]),
            new Event('cards_received', ['player' => $player, 'cards' => array_map(fn (int $i) => ['instance' => $i, 'card' => $deck->definitionId($i)], $found)], only: $player),
        ];
    }

    /** @return list<Event> The enemy loses Energy. */
    public function drainEnergy(int $victim, int $amount): array
    {
        $p = $this->players[$victim];
        $lost = min($amount, $p->energy);
        $p->energy -= $lost;

        return $lost === 0 ? [] : [new Event('energy_drained', ['player' => $victim, 'amount' => $lost])];
    }

    /** @return list<Event> The enemy discards cards chosen at random from its hand. The discard pile is face up. */
    public function discardRandom(int $victim, int $count): array
    {
        $deck = $this->players[$victim]->deck;
        if ($deck->hand === []) {
            return [];
        }
        $picked = array_slice($this->rng->shuffleArray($deck->hand), 0, $count);
        $ids = [];
        foreach ($picked as $instance) {
            $ids[] = $deck->definitionId($instance);
            $deck->discardFromHand($instance);
        }

        return [new Event('cards_discarded', ['player' => $victim, 'cards' => $ids])];
    }

    /** @return list<Event> Jump to an open hex: claims it, and sets off a trap there. */
    public function blinkTo(int $player, Hex $hex): array
    {
        $p = $this->players[$player];
        $from = $p->hex;
        $p->hex = $hex;
        $events = [new Event('champion_moved', ['player' => $player, 'from' => $from->key(), 'path' => [$hex->key()]])];
        $before = $this->board->ownerOf($hex);
        if ($this->board->claim($hex, $player) && $before !== $player) {
            $events[] = new Event('tile_claimed', ['hex' => $hex->key(), 'owner' => $player, 'previous_owner' => $before]);
        }
        [$trapEvents] = $this->springTrap($player, $hex, true);

        return [...$events, ...$trapEvents];
    }

    /** @return list<Event> Drag every enemy within $radius toward the caster. */
    public function pullAll(int $source, int $amount, int $radius): array
    {
        $me = $this->players[$source]->hex;
        $events = [];
        foreach ($this->players as $id => $other) {
            if ($id !== $source && ! $this->areAllies($source, $id) && $other->hex !== null && $other->isAlive() && $other->hex->distanceTo($me) <= $radius && $this->canSee($me, $other->hex)) {
                array_push($events, ...$this->forceMove($source, $id, 'pull', $amount));
            }
        }

        return $events;
    }

    /**
     * Take back the most recently discarded cards (not the one being played). The discard pile is face up, so everyone sees which.
     *
     * @return list<Event>
     */
    public function recallCards(int $player, int $count): array
    {
        $deck = $this->players[$player]->deck;
        $got = $deck->recall($count, $this->resolving);
        if ($got === []) {
            return [];
        }

        return [
            new Event('cards_recalled', ['player' => $player, 'cards' => array_map(fn (int $i) => $deck->definitionId($i), $got)]),
            new Event('cards_received', ['player' => $player, 'cards' => array_map(fn (int $i) => ['instance' => $i, 'card' => $deck->definitionId($i)], $got)], only: $player),
        ];
    }

    /** @return list<Event> Shuffle the discard pile into the draw pile. */
    public function recycleDiscard(int $player): array
    {
        $p = $this->players[$player];
        $moved = $p->deck->recycle($this->rng, $this->resolving);
        $p->peek = 0;

        return $moved === 0 ? [] : [new Event('discard_recycled', ['player' => $player, 'count' => $moved])];
    }

    /** @return list<Event> Let the player see the top cards of their draw pile. Only they are told which. */
    public function foresight(int $player, int $count): array
    {
        $p = $this->players[$player];
        $p->peek = max($p->peek, min($count, count($p->deck->draw)));

        return [new Event('foresight', ['player' => $player, 'count' => $p->peek])];
    }

    /**
     * Draw cards into a player's hand. Everyone is told how many; only the drawer is told which.
     *
     * @return list<Event>
     */
    public function drawCards(int $player, int $count): array
    {
        $deck = $this->players[$player]->deck;
        ['drawn' => $drawn, 'reshuffled' => $reshuffled] = $deck->draw($count, $this->rng);
        if ($drawn === [] && ! $reshuffled) {
            return [];
        }

        $p = $this->players[$player];
        $p->peek = $reshuffled ? 0 : max(0, $p->peek - count($drawn));
        $events = [new Event('cards_drawn', ['player' => $player, 'count' => count($drawn), 'reshuffled' => $reshuffled])];
        $events[] = new Event('cards_received', [
            'player' => $player,
            'cards' => array_map(fn (int $i) => ['instance' => $i, 'card' => $deck->definitionId($i)], $drawn),
        ], only: $player);

        return $events;
    }

    /**
     * Play an Action or Item from hand during the Play phase: pay its cost, resolve its effects, discard it.
     *
     * @return list<Event>
     */
    /** The hand card whose effects are being applied right now (it is already in the discard pile): effects that look through the discard pile skip it. */
    public ?int $resolving = null;

    public function playCard(int $player, int $instance, ?CardTarget $target = null): array
    {
        $this->assertActive($player, Phase::Play);
        if ($this->registry === null) {
            throw new RuleViolation('This match has no cards.');
        }
        $deck = $this->players[$player]->deck;
        $cardId = $this->cardIdOf($player, $instance) ?? throw new RuleViolation('That card is not in your hand.');
        $card = $this->registry->card($cardId);
        if ($why = $this->signatureBlocker($player, $instance)) {
            throw new RuleViolation($why);
        }

        if ($card->type === CardType::Reaction) {
            throw new RuleViolation('Reactions are played in response to something, not on your own turn.');
        }
        if ($card->subtype !== null && ! in_array($card->subtype, ['consumable', 'trap', 'equipment'], true)) {
            throw new RuleViolation('That kind of Item cannot be played yet.');
        }
        if ($card->cost > $this->players[$player]->energy) {
            throw new RuleViolation('Not enough Energy.');
        }
        $target ??= new CardTarget;
        $this->assertValidTarget($player, $card->target, $card->range, $target, $card->effects, $card);
        if ($card->subtype === 'equipment') {
            if ($this->slotsUsed($player) >= $this->slotCapacity($player)) {
                throw new RuleViolation('All your item slots are full (drones count).');
            }
            $this->spendEnergy($player, $card->cost);
            $deck->takeIntoPlay($instance);
            $this->players[$player]->equipment[] = ['instance' => $instance, 'card' => $card->id, 'charge' => 0];

            return [new Event('equipment_played', ['player' => $player, 'instance' => $instance, 'card' => $card->id, 'cost' => $card->cost])];
        }

        $this->turn['cards']++;
        if (array_filter($card->effects, fn ($e) => ($e['type'] ?? '') === 'damage') !== []) {
            $this->turn['attacks']++;
        }
        $this->spendEnergy($player, $card->cost);
        if ($instance < 0) {
            $this->players[$player]->sigActionUsed = true; // a signature card stays on the sheet
        } else {
            $deck->discardFromHand($instance);
        }
        // a trap is set in secret: everyone learns that one was set, not what it was or where
        $events = [$card->subtype === 'trap'
            ? new Event('trap_set', ['player' => $player, 'instance' => $instance, 'cost' => $card->cost])
            : new Event('card_played', [
                'player' => $player, 'instance' => $instance, 'card' => $card->covert ? null : $card->id, 'cost' => $card->cost,
                'target_player' => $target->player, 'target_hex' => $target->hex?->key(),
            ])];

        if ($card->target === TargetKind::Enemy && $target->player === null && $target->hex !== null) {
            // shooting down a drone: it simply dies, with no window and no struggle
            $owner = $this->droneAt($target->hex);

            return [...$events, ...($owner === null ? [] : $this->destroyDrone($owner, $target->hex, $player, 'shot'))];
        }
        $damaged = $card->unblockable ? [] : $this->affectedOpponents($player, $card, $target);
        if ($damaged === []) {
            $this->resolving = $instance;

            return $this->endsTurnAfter($card, $player, [...$events, ...(new EffectResolver)->apply($this, $player, $card, $target)]);
        }

        $responders = array_keys($damaged);
        $this->pending = [
            'stage' => 'respond', 'contested' => false, 'contest_bid' => 0, 'struggle' => null,
            'source' => $player, 'instance' => $instance, 'card' => $card->id,
            'target_player' => $target->player, 'target_hex' => $target->hex?->key(), 'target_item' => $target->item,
            'responders' => $responders, 'index' => 0, 'damaged' => $damaged,
            'mods' => array_map(fn () => ['reduce' => 0, 'cancel' => false, 'bonus' => 0, 'anchor' => false, 'survive' => false, 'retaliate' => 0], $damaged),
        ];

        return [...$events, $this->windowEvent()];
    }

    /** Whose move the open window is waiting on: a responder, or whoever is to bid in a Power Struggle. */
    public function reactionResponder(): ?int
    {
        if ($this->pending === null) {
            return null;
        }

        return $this->stage() === 'struggle' ? $this->pending['struggle']['turn'] : $this->pending['responders'][$this->pending['index']];
    }

    /** 'respond', 'struggle', or null when nothing is open. */
    public function stage(): ?string
    {
        return $this->pending === null ? null : ($this->pending['stage'] ?? 'respond');
    }

    /**
     * Answer a Contestable card by starting a Power Struggle over it, opening with $bid Energy.
     * It is the target's one answer to the card: they cannot also play a Reaction.
     *
     * @return list<Event>
     */
    public function contest(int $player, int $bid, array $pitch = []): array
    {
        $this->assertResponder($player);
        $card = $this->registry->card($this->pending['card']);
        if ($card->contest !== ContestClass::Contestable || $this->pending['target_player'] !== $player) {
            throw new RuleViolation('You cannot contest that card.');
        }
        if ($bid < 1) {
            throw new RuleViolation('Open the struggle with at least 1 Energy.');
        }
        [$credit, $events] = $this->pitchIntoBid($player, $pitch, 0, 0, $bid);
        $this->pending['contested'] = true;
        $this->pending['contest_bid'] = $bid;
        $this->pending['contest_credit'] = $credit;
        $this->pending['contest_cards'] = count($pitch);
        $this->pending['contest_ids'] = $this->lastPitched;

        return [...$events, new Event('struggle_contested', ['player' => $player, 'card' => $card->id, 'bid' => $bid]), ...$this->advanceWindow()];
    }

    /**
     * Discard cards from hand to count their pitch value toward a bid (they are lost whatever happens). Returns the
     * side's total credit and the events. A bid is paid from credit first, then Energy.
     *
     * @param  list<int>  $instances
     * @return array{0: int, 1: list<Event>}
     */
    /** @var list<string> the cards the last pitchIntoBid threw away */
    private array $lastPitched = [];

    private function pitchIntoBid(int $player, array $instances, int $credit, int $used, int $bid): array
    {
        $this->lastPitched = [];
        $p = $this->players[$player];
        $instances = array_values(array_unique(array_map('intval', $instances)));
        if ($used + count($instances) > $this->rules->struggleCards) {
            throw new RuleViolation("At most {$this->rules->struggleCards} cards can be pitched into one struggle.");
        }
        $events = [];
        $add = 0;
        foreach ($instances as $instance) {
            if (! $p->deck->inHand($instance)) {
                throw new RuleViolation('That card is not in your hand.');
            }
            $card = $this->registry->card($p->deck->definitionId($instance));
            if ($card->pitch < 1) {
                throw new RuleViolation("{$card->name} cannot be pitched.");
            }
            $add += $card->pitch;
        }
        if ($bid - ($credit + $add) > $p->energy) {
            throw new RuleViolation('Not enough Energy, even with those cards.');
        }
        foreach ($instances as $instance) {
            $card = $this->registry->card($p->deck->definitionId($instance));
            $p->deck->discardFromHand($instance);
            $events[] = new Event('card_pitched', ['player' => $player, 'instance' => $instance, 'card' => $card->id, 'gained' => 0, 'into_bid' => $card->pitch]);
            $this->lastPitched[] = $card->id;
        }

        return [$credit + $add, $events];
    }

    /** The most this player could bid right now: Energy, credit already pitched in, and the best cards they may still pitch. */
    public function bidCeiling(int $player): int
    {
        $s = $this->pending['struggle'] ?? null;
        $key = $s === null || $player === $s['attacker'] ? 'a' : 'd';
        $left = $this->rules->struggleCards - ($s[$key.'_n'] ?? 0);
        $values = [];
        foreach ($this->players[$player]->deck->hand as $instance) {
            $values[] = $this->registry->card($this->players[$player]->deck->definitionId($instance))->pitch;
        }
        rsort($values);

        return $this->players[$player]->energy + ($s[$key.'_credit'] ?? 0) + array_sum(array_slice($values, 0, max(0, $left)));
    }

    /** Raise the standing bid in a Power Struggle. A bid is your total commitment, not an addition to it. @return list<Event> */
    public function bid(int $player, int $amount, array $pitch = []): array
    {
        $this->assertResponder($player, 'struggle');
        $standing = $this->standingBid();
        if ($amount <= $standing) {
            throw new RuleViolation("You must bid more than {$standing}.");
        }
        $s = &$this->pending['struggle'];
        $key = $player === $s['attacker'] ? 'a' : 'd';
        [$credit, $events] = $this->pitchIntoBid($player, $pitch, $s[$key.'_credit'] ?? 0, $s[$key.'_n'] ?? 0, $amount);
        $s[$key.'_credit'] = $credit;
        $s[$key.'_n'] = ($s[$key.'_n'] ?? 0) + count($pitch);
        $s[$key.'_ids'] = [...($s[$key.'_ids'] ?? []), ...$this->lastPitched];
        $s[$key.'_bid'] = $amount;
        $s['turn'] = $player === $s['attacker'] ? $s['defender'] : $s['attacker'];

        return [...$events, new Event('struggle_bid', ['player' => $player, 'bid' => $amount]), ...$this->struggleAdvance()];
    }

    /** Give up the struggle. Both sides still pay what they committed. @return list<Event> */
    public function concede(int $player): array
    {
        $this->assertResponder($player, 'struggle');

        return $this->concedeFor($player, false);
    }

    /** The other side's committed Energy: what the player to act has to beat. */
    public function standingBid(): int
    {
        $s = $this->pending['struggle'];

        return $s['turn'] === $s['attacker'] ? $s['d_bid'] : $s['a_bid'];
    }

    /** @return list<Event> */
    private function concedeFor(int $player, bool $automatic): array
    {
        $s = $this->pending['struggle'];
        $winner = $player === $s['attacker'] ? $s['defender'] : $s['attacker'];

        return $this->endStruggle($winner, [new Event('struggle_conceded', ['player' => $player, 'automatic' => $automatic])]);
    }

    /** Someone who cannot afford to raise has nothing to decide: they concede. @return list<Event> */
    private function struggleAdvance(): array
    {
        $actor = $this->pending['struggle']['turn'];
        if ($this->bidCeiling($actor) <= $this->standingBid()) {
            return $this->concedeFor($actor, true);
        }

        return [];
    }

    /** @return list<Event> */
    private function beginStruggle(CardDefinition $card): array
    {
        $contested = $this->pending['contested'];
        $attacker = $this->pending['source'];
        $defender = $this->pending['target_player'];
        $this->pending['stage'] = 'struggle';
        $this->pending['struggle'] = [
            'attacker' => $attacker, 'defender' => $defender, 'a_bid' => 0,
            'd_bid' => $contested ? $this->pending['contest_bid'] : 0,
            'a_credit' => 0, 'a_n' => 0,
            'd_credit' => $contested ? ($this->pending['contest_credit'] ?? 0) : 0, 'd_n' => $contested ? ($this->pending['contest_cards'] ?? 0) : 0,
            'a_ids' => [], 'd_ids' => $contested ? ($this->pending['contest_ids'] ?? []) : [],
            // a High Stakes card puts the target on the spot first; a contest the target opened is answered by the attacker
            'turn' => $contested ? $attacker : $defender,
        ];

        return [
            new Event('struggle_started', ['attacker' => $attacker, 'defender' => $defender, 'card' => $card->id, 'high_stakes' => $card->contest === ContestClass::HighStakes]),
            ...$this->struggleAdvance(),
        ];
    }

    /**
     * The struggle is over: both sides pay what they committed, the winner's prizes are added to the card, and the card resolves.
     *
     * @param  list<Event>  $events
     * @return list<Event>
     */
    private function endStruggle(int $winner, array $events): array
    {
        $pending = $this->pending;
        $s = $pending['struggle'];
        $card = $this->registry->card($pending['card']);
        // a bid is paid from the cards pitched into it first, then Energy
        $this->players[$s['attacker']]->energy -= max(0, $s['a_bid'] - ($s['a_credit'] ?? 0));
        $this->players[$s['defender']]->energy -= max(0, $s['d_bid'] - ($s['d_credit'] ?? 0));

        $mods = $pending['mods'];
        $prizes = $card->struggle[$winner === $s['attacker'] ? 'attacker_wins' : 'defender_wins'];
        array_push($events, ...$this->payouts($winner, 'struggle_win'));
        $events[] = new Event('struggle_resolved', [
            'winner' => $winner, 'attacker' => $s['attacker'], 'defender' => $s['defender'], 'card' => $card->id, 'attacker_spent' => $s['a_bid'], 'defender_spent' => $s['d_bid'],
            'prizes' => array_map(fn (array $p) => $p['type'].(isset($p['amount']) ? ':'.$p['amount'] : ''), $prizes),
        ]);
        // cards the winner pitched into the bid pay out their own clause
        foreach ($s[$winner === $s['attacker'] ? 'a_ids' : 'd_ids'] ?? [] as $pitchedId) {
            $clause = $this->registry->card($pitchedId)->struggleWin;
            if ($clause === null) {
                continue;
            }
            $events[] = new Event('struggle_clause', ['player' => $winner, 'card' => $pitchedId, 'type' => $clause['type'], 'amount' => $clause['amount']]);
            switch ($clause['type']) {
                case 'draw':
                    array_push($events, ...$this->drawCards($winner, $clause['amount']));
                    break;
                case 'gain_energy':
                    $gained = $this->gainEnergy($winner, $clause['amount']);
                    $events[] = new Event('energy_gained', ['player' => $winner, 'amount' => $gained, 'energy' => $this->players[$winner]->energy]);
                    break;
                case 'heal':
                    $w = $this->players[$winner];
                    $before = $w->health;
                    $w->health = min($w->stats->health, $w->health + $clause['amount']);
                    $events[] = new Event('healed', ['player' => $winner, 'amount' => $w->health - $before, 'health' => $w->health]);
                    break;
            }
        }
        foreach ($prizes as $prize) {
            switch ($prize['type']) {
                case 'extra_damage':
                    $mods[$s['defender']]['bonus'] += $prize['amount'];
                    break;
                case 'reduce_damage':
                    $mods[$s['defender']]['reduce'] += $prize['amount'];
                    break;
                case 'cancel':
                    $mods[$s['defender']]['cancel'] = true;
                    break;
                case 'draw':
                    array_push($events, ...$this->drawCards($winner, $prize['amount']));
                    break;
                case 'gain_energy':
                    $gained = $this->gainEnergy($winner, $prize['amount']);
                    $events[] = new Event('energy_gained', ['player' => $winner, 'amount' => $gained, 'energy' => $this->players[$winner]->energy]);
                    break;
            }
        }

        return [...$events, ...$this->finishCard($pending, $mods)];
    }

    /**
     * Answer the open window with a Reaction from hand. Only the player whose turn it is to respond may do this.
     * $choice is the hex for cards that move you (Fall Back).
     *
     * @return list<Event>
     */
    public function react(int $player, int $instance, ?Hex $choice = null): array
    {
        $this->assertResponder($player);
        if ($why = $this->reactionBlocker($player, $instance)) {
            throw new RuleViolation($why);
        }
        $p = $this->players[$player];
        $card = $this->registry->card($this->cardIdOf($player, $instance));

        $retreat = null;
        if ($this->hasEffect($card, 'retreat')) {
            $legal = array_map(fn (Hex $h) => $h->key(), $this->retreatHexes($player));
            if ($choice === null || ! in_array($choice->key(), $legal, true)) {
                throw new RuleViolation('Choose an empty hex next to your Champion to retreat to.');
            }
            $retreat = $choice;
        }

        $this->spendEnergy($player, $card->cost);
        if ($instance < 0) {
            $p->sigReactionUsed = true;
            $p->sigReactionRest = max(0, $this->rules->signatureReactionCooldown) * count($this->order) + ($this->rules->signatureReactionCooldown > 0 ? 1 : 0);
        } else {
            $p->deck->discardFromHand($instance);
        }
        $events = [new Event('reaction_played', ['player' => $player, 'instance' => $instance, 'card' => $card->id, 'cost' => $card->cost])];

        foreach ($card->effects as $effect) {
            switch ($effect['type']) {
                case 'reduce_damage':
                    $this->pending['mods'][$player]['reduce'] += $effect['amount'];
                    break;
                case 'cancel':
                    $this->pending['mods'][$player]['cancel'] = true;
                    break;
                case 'anchor':
                    $this->pending['mods'][$player]['anchor'] = true;   // no pull, push or swap from that card
                    break;
                case 'retaliate':
                    $this->pending['mods'][$player]['retaliate'] += $effect['amount'];   // the attacker is hurt back
                    break;
                case 'survive':
                    $this->pending['mods'][$player]['survive'] = true;  // that card cannot take the last Health
                    break;
                case 'draw_self':
                    array_push($events, ...$this->drawCards($player, $effect['amount']));
                    break;
                case 'gain_energy':
                    $this->gainEnergy($player, $effect['amount']);
                    break;
                case 'cloak':
                    array_push($events, ...$this->cloakPlayer($player));
                    break;
                case 'renown':
                    array_push($events, ...$this->gainRenown($player, $effect['amount']));
                    break;
                case 'retreat':
                    $from = $p->hex;
                    $p->hex = $retreat;
                    $events[] = new Event('champion_moved', ['player' => $player, 'from' => $from->key(), 'path' => [$retreat->key()]]);
                    $before = $this->board->ownerOf($retreat);
                    if ($this->board->claim($retreat, $player) && $before !== $player) {
                        $events[] = new Event('tile_claimed', ['hex' => $retreat->key(), 'owner' => $player, 'previous_owner' => $before]);
                    }
                    break;
            }
        }

        return [...$events, ...$this->advanceWindow()];
    }

    /** Decline to respond. */
    public function passReaction(int $player): array
    {
        $this->assertResponder($player);

        return [new Event('reaction_passed', ['player' => $player]), ...$this->advanceWindow()];
    }

    /** Close the current responder's turn to respond because they ran out of time. The caller (not the engine) knows about clocks. */
    public function forcePass(): array
    {
        if ($this->pending === null) {
            throw new RuleViolation('Nothing is waiting for a response.');
        }
        $who = $this->reactionResponder();
        $timedOut = new Event('reaction_timed_out', ['player' => $who]);

        // out of time in a struggle means giving it up; in a window, passing
        return $this->stage() === 'struggle' ? [$timedOut, ...$this->concedeFor($who, false)] : [$timedOut, ...$this->advanceWindow()];
    }

    private function assertResponder(int $player, string $stage = 'respond'): void
    {
        if ($this->isFinished()) {
            throw new RuleViolation('The match is over.');
        }
        if ($this->pending === null) {
            throw new RuleViolation('There is nothing to respond to.');
        }
        if ($this->stage() !== $stage) {
            throw new RuleViolation($stage === 'respond' ? 'A Power Struggle is under way: bid or concede.' : 'There is no Power Struggle to bid in.');
        }
        if ($player !== $this->reactionResponder()) {
            throw new RuleViolation($stage === 'respond' ? 'It is not your turn to respond.' : 'It is not your turn to bid.');
        }
    }

    /** Why this card cannot be played as a Reaction right now, or null if it can. */
    private function reactionBlocker(int $player, int $instance): ?string
    {
        $p = $this->players[$player];
        $cardId = $this->cardIdOf($player, $instance);
        if ($cardId === null) {
            return 'That card is not in your hand.';
        }
        if ($why = $this->signatureBlocker($player, $instance)) {
            return $why;
        }
        $card = $this->registry->card($cardId);
        if ($card->type !== CardType::Reaction) {
            return 'Only a Reaction can be played now.';
        }
        if ($card->trigger === 'damaged' && ! ($this->pending['damaged'][$player] ?? false)) {
            return 'That card is not going to damage you.';
        }
        $incoming = $this->registry->card($this->pending['card']);
        if ($card->answers !== null && ! in_array($incoming->contest->value, $card->answers, true)) {
            return 'This Reaction cannot answer a '.str_replace('_', ' ', $incoming->contest->value).' card.';
        }
        if ($p->silenced) {
            return 'You are silenced: no Reactions this turn.';
        }
        if ($card->cost > $p->energy) {
            return 'Not enough Energy.';
        }
        if ($this->hasEffect($card, 'retreat') && $this->retreatHexes($player) === []) {
            return 'Nowhere to retreat to.';
        }

        return null;
    }

    public function hasEffect(CardDefinition $card, string $type): bool
    {
        return in_array($type, array_column($card->effects, 'type'), true);
    }

    /** @return list<Hex> */
    private function retreatHexes(int $player): array
    {
        $hex = $this->players[$player]->hex;

        return $hex === null ? [] : array_values(array_filter($this->board->grid->neighbors($hex), fn (Hex $h) => $this->championAt($h) === null && $this->board->isPassable($h) && ! $this->board->hasWall($hex, $h) && $this->droneAt($h) === null));
    }

    /**
     * Who a card will affect, in the order they get to respond (turn order after the player), and whether it damages them.
     *
     * @return array<int, bool>
     */
    /** The enemies standing next to $source with no wall between them. @return list<int> */
    /** Teammates (never yourself): they cannot be targeted, hurt or pulled by your cards. */
    public function areAllies(int $a, int $b): bool
    {
        $t = $this->rules->teams;

        return $a !== $b && isset($t[$a], $t[$b]) && $t[$a] === $t[$b];
    }

    /** Tiles held by a player's whole team (just their own when playing alone). */
    public function teamTiles(int $id): int
    {
        $sum = $this->board->countOwnedBy($id);
        foreach ($this->players as $other => $_) {
            $sum += $this->areAllies($id, $other) ? $this->board->countOwnedBy($other) : 0;
        }

        return $sum;
    }

    public function adjacentFoes(int $source): array
    {
        $me = $this->players[$source]->hex;
        $found = [];
        foreach ($this->players as $id => $other) {
            if ($id !== $source && ! $this->areAllies($source, $id) && $other->hex !== null && $me !== null && $other->hex->distanceTo($me) === 1 && ! $this->board->hasWall($me, $other->hex)) {
                $found[] = $id;
            }
        }

        return $found;
    }

    private function affectedOpponents(int $source, CardDefinition $card, CardTarget $target): array
    {
        $affected = [];
        if ($card->target === TargetKind::Enemy && $target->player !== null) {
            $affected[$target->player] = false;
        }
        foreach ($card->effects as $effect) {
            if (($effect['type'] ?? '') !== 'damage') {
                continue;
            }
            $to = $effect['to'] ?? 'target';
            if ($to === 'target' && $target->player !== null) {
                $affected[$target->player] = true;
            } elseif ($to === 'adjacent_enemies') {
                foreach ($this->adjacentFoes($source) as $id) {
                    $affected[$id] = true;
                }
            }
        }

        $ordered = [];
        $n = count($this->order);
        $at = array_search($source, $this->order, true);
        for ($k = 1; $k < $n; $k++) {
            $id = $this->order[($at + $k) % $n];
            if (isset($affected[$id]) && $this->players[$id]->isAlive()) {
                $ordered[$id] = $affected[$id];
            }
        }

        return $ordered;
    }

    private function windowEvent(): Event
    {
        return new Event('reaction_window_opened', ['player' => $this->reactionResponder(), 'source' => $this->pending['source'], 'card' => $this->pending['card']]);
    }

    /** @return list<Event> */
    private function advanceWindow(): array
    {
        $this->pending['index']++;
        if ($this->pending['index'] < count($this->pending['responders'])) {
            return [$this->windowEvent()];
        }

        return $this->resolvePending();
    }

    /**
     * Everyone has answered. A card that survived and can be contested may now start a Power Struggle; otherwise it resolves.
     *
     * @return list<Event>
     */
    private function resolvePending(): array
    {
        $pending = $this->pending;
        $card = $this->registry->card($pending['card']);
        $mods = $pending['mods'];
        $events = [];

        // a target that retreated out of range is no longer a legal target
        $victim = $pending['target_player'];
        if ($card->target === TargetKind::Enemy && $victim !== null && ! $mods[$victim]['cancel']) {
            $source = $this->players[$pending['source']];
            $range = $card->range ?? $this->rangeOf($pending['source']);
            if ($this->players[$victim]->hex === null || $source->hex === null || $this->reachKind($pending['source'], $this->players[$victim]->hex, $range, $card->range === null, $card->fromDrone, $card->pierce) !== null) {
                $mods[$victim]['cancel'] = true;
                $events[] = new Event('action_fizzled', ['card' => $card->id, 'target' => $victim]);
            }
        }

        // a card nobody cancelled can still be fought over; one that was has nothing left to fight over
        if ($victim !== null && ! $mods[$victim]['cancel'] && $card->target === TargetKind::Enemy
            && ($card->contest === ContestClass::HighStakes || ($card->contest === ContestClass::Contestable && $pending['contested']))) {
            $this->pending['mods'] = $mods;

            return [...$events, ...$this->beginStruggle($card)];
        }

        return [...$events, ...$this->finishCard($pending, $mods)];
    }

    /** Close the window and let the card do what it says, adjusted by everything decided around it. @return list<Event> */
    private function finishCard(array $pending, array $mods): array
    {
        $this->pending = null;
        $card = $this->registry->card($pending['card']);
        $target = new CardTarget($pending['target_player'], $pending['target_hex'] === null ? null : Hex::fromKey($pending['target_hex']), $pending['target_item'] ?? null);

        $this->resolving = $pending['instance'];

        return $this->endsTurnAfter($card, $pending['source'], (new EffectResolver)->apply($this, $pending['source'], $card, $target, $mods));
    }

    /**
     * A card that says it ends your turn does so once it has fully resolved (after any reaction or struggle), unless the turn is
     * already over because something in it ended the match or knocked the player out.
     *
     * @param  list<Event>  $events
     * @return list<Event>
     */
    private function endsTurnAfter(CardDefinition $card, int $player, array $events): array
    {
        if (! $card->endsTurn || $this->isFinished() || $this->pending !== null || $player !== $this->activePlayerId() || $this->phase === Phase::Respawn) {
            return $events;
        }

        return [...$events, ...$this->finishTurn()];
    }

    /** @param  list<array<string, mixed>>  $effects */
    private function assertValidTarget(int $player, TargetKind $kind, ?int $range, CardTarget $target, array $effects, ?CardDefinition $card = null): void
    {
        $me = $this->players[$player];
        $fromDrones = $card?->fromDrone ?? false;
        $networkOk = $range === null;   // only cards that use the Champion's own Range can travel the network
        $range ??= $this->rangeOf($player);

        switch ($kind) {
            case TargetKind::None:
            case TargetKind::Self:
                return;
            case TargetKind::Enemy:
                if ($target->player === null && $target->hex !== null) {
                    // shooting a drone: any card that deals damage to its target will do, and nothing can answer it
                    $owner = $this->droneAt($target->hex);
                    $hits = array_filter($effects, fn ($e) => ($e['type'] ?? '') === 'damage' && ($e['to'] ?? 'target') === 'target') !== [];
                    if ($owner === null || $owner === $player || $this->areAllies($owner, $player) || ! $hits) {
                        throw new RuleViolation('Choose an enemy Champion, or an enemy drone to shoot down.');
                    }
                    $why = $this->reachKind($player, $target->hex, $range, false, $fromDrones, $card?->pierce ?? false);
                    if ($why !== null) {
                        throw new RuleViolation($why === 'range' ? 'That drone is out of range.' : 'Something is blocking the line of sight.');
                    }

                    return;
                }
                $victim = $this->players[$target->player ?? -1] ?? null;
                if ($victim === null || $target->player === $player || $this->areAllies($player, $target->player) || ! $victim->isAlive()) {
                    throw new RuleViolation('Choose an enemy Champion.');
                }
                if ($victim->cloaked && $victim->hex !== null && $me->hex !== null && $victim->hex->distanceTo($me->hex) > 1) {
                    throw new RuleViolation('That Champion is cloaked: you can only target it from next to it.');
                }
                $reach = $this->reachKind($player, $victim->hex, $range, $networkOk, $fromDrones, $card?->pierce ?? false);
                if ($reach === 'range') {
                    throw new RuleViolation('That enemy is out of range.');
                }
                foreach ($effects as $effect) {
                    if (in_array($effect['type'] ?? '', ['destroy_equipment', 'steal_equipment'], true) && ($target->item === null || $this->equipmentOf($target->player, $target->item) === null)) {
                        throw new RuleViolation('Choose a piece of their equipment to destroy.');
                    }
                }
                if ($reach === 'sight') {
                    throw new RuleViolation('Something is blocking the line of sight.');
                }
                foreach ($effects as $effect) {
                    if (($effect['type'] ?? '') === 'ram' && $this->ramPath($player, $target->player) === null) {
                        throw new RuleViolation('Something is in the way of the charge.');
                    }
                }

                return;
            case TargetKind::Tile:
                if ($target->hex === null || ! $this->board->grid->contains($target->hex)) {
                    throw new RuleViolation('Choose a hex on the board.');
                }
                if ($card?->droneTarget) {
                    if ($this->droneAt($target->hex) !== $player || in_array($target->hex->key(), array_map(fn ($p) => $p->hex?->key(), $this->players), true)) {
                        throw new RuleViolation('Choose one of your own drones.');
                    }
                    foreach ($effects as $effect) {
                        if (($effect['type'] ?? '') === 'blink' && $target->hex->key() === $me->hex->key()) {
                            throw new RuleViolation('You are already there.');
                        }
                    }

                    return;
                }
                $reach = $this->reachKind($player, $target->hex, $range, $networkOk, $fromDrones, $card?->pierce ?? false);
                if ($reach === 'range') {
                    throw new RuleViolation('That hex is out of range.');
                }
                if ($reach === 'sight') {
                    throw new RuleViolation('Something is blocking the line of sight.');
                }
                foreach ($effects as $effect) {
                    if (($effect['type'] ?? '') === 'overgrow' && ($this->board->ownerOf($target->hex) !== $player || $this->board->terrainAt($target->hex) !== Terrain::Plain)) {
                        throw new RuleViolation('Choose a plain tile you own.');
                    }
                    if (($effect['type'] ?? '') === 'deploy_drone') {
                        $this->assertDroneRoom($player, $target->hex);
                    }
                    if (($effect['type'] ?? '') === 'place_trap') {
                        if (! $this->board->isPassable($target->hex) || $this->championAt($target->hex) !== null) {
                            throw new RuleViolation('A trap needs an open tile.');
                        }
                        if ($this->board->trapAt($target->hex) !== null) {
                            throw new RuleViolation('There is already a trap there.');
                        }
                    }
                    if (($effect['type'] ?? '') === 'blink' && (! $this->board->isPassable($target->hex) || $this->championAt($target->hex) !== null || $target->hex->key() === $me->hex->key())) {
                        throw new RuleViolation('You need an open hex to jump to.');
                    }
                    if (($effect['type'] ?? '') === 'claim_tile' && ! $this->board->isClaimable($target->hex)) {
                        throw new RuleViolation('That tile cannot be claimed.');
                    }
                }
        }
    }

    /**
     * Enemy traps this player can currently see: those within range of a Communications Array they own.
     * Worked out when asked, so losing the Array takes the sight away with it.
     *
     * @return array<string, string> hex key => kind
     */
    public function spottedTraps(int $player): array
    {
        $arrays = array_filter($this->board->tilesOf(Terrain::CommsArray), fn (Hex $a) => $this->board->ownerOf($a) === $player);
        $seen = [];
        foreach ($this->board->allTraps() as $key => $trap) {
            if ($trap['owner'] === $player) {
                continue;
            }
            foreach ($arrays as $array) {
                if ($array->distanceTo(Hex::fromKey($key)) <= $this->rules->commsRadius) {
                    $seen[$key] = $trap['kind'];
                    break;
                }
            }
        }

        return $seen;
    }

    /** Whether nothing between two hexes blocks sight. Symmetric: A sees B exactly when B sees A. */
    /** Every hex of the network: the tiles $player owns that connect, unbroken, to the one they stand on, plus the hexes touching them. @return array<string, true> */
    public function networkHexes(int $player): array
    {
        $me = $this->players[$player];
        $reach = [];
        if ($me->hex === null) {
            return $reach;
        }
        $seen = [$me->hex->key() => true];
        $queue = [$me->hex];
        while ($queue) {
            $h = array_shift($queue);
            $reach[$h->key()] = true;
            foreach ($h->neighbors() as $n) {
                if (! $this->board->grid->contains($n) || $this->board->hasWall($h, $n)) {
                    continue;   // roots grow round a wall, not through it
                }
                $reach[$n->key()] = true;
                if (! isset($seen[$n->key()]) && $this->board->ownerOf($n) === $player) {
                    $seen[$n->key()] = true;
                    $queue[] = $n;
                }
            }
        }

        return $reach;
    }

    /** null when $to can be aimed at; otherwise 'range' or 'sight' for what stops it. A Conduit Champion may also reach anything on or touching its network, through walls. */
    private function reachKind(int $player, Hex $to, int $range, bool $networkOk, bool $fromDrones = false, bool $pierce = false): ?string
    {
        $from = $this->players[$player]->hex;
        $far = $to->distanceTo($from) > $range;
        $blind = ! $far && ! $this->canSee($from, $to, $pierce);
        if (! $far && ! $blind) {
            return null;
        }
        if ($fromDrones) {
            foreach ($this->players[$player]->drones as $key) {
                $d = Hex::fromKey($key);
                if ($d->distanceTo($to) <= $range && $this->canSee($d, $to, $pierce)) {
                    return null;
                }
            }
        }
        if ($networkOk && $this->hasPerk($player, 'roots') && isset($this->networkHexes($player)[$to->key()])) {
            return null;
        }

        return $far ? 'range' : 'sight';
    }

    /** Whether a hit on $victim goes by the network rather than by ordinary Range and sight: those hits are weaker. */
    public function isNetworkShot(int $source, int $victim): bool
    {
        $v = $this->players[$victim]->hex;

        return $v !== null && $this->hasPerk($source, 'roots')
            && ($v->distanceTo($this->players[$source]->hex) > $this->rangeOf($source, false) || ! $this->canSee($this->players[$source]->hex, $v));
    }

    public function canSee(Hex $a, Hex $b, bool $pierce = false): bool
    {
        [$from, $to] = strcmp($a->key(), $b->key()) <= 0 ? [$a, $b] : [$b, $a];
        if (! $pierce && $this->board->wallBetween($from, $to)) {
            return false;
        }

        return $this->board->grid->hasLineOfSight($from, $to, fn (Hex $h) => $this->board->terrainAt($h)->blocksSight());
    }

    /** Add Energy up to the cap. Returns how much was actually gained. */
    public function gainEnergy(int $player, int $amount): int
    {
        $p = $this->players[$player];
        $gained = max(0, min($amount, $this->energyCapOf($player) - $p->energy));
        $p->energy += $gained;

        return $gained;
    }

    public function spendEnergy(int $player, int $amount): void
    {
        $p = $this->players[$player];
        if ($amount > $p->energy) {
            throw new RuleViolation('Not enough Energy.');
        }
        $p->energy -= $amount;
    }

    public function championAt(Hex $hex): ?int
    {
        foreach ($this->players as $id => $p) {
            if ($p->hex !== null && $p->hex->equals($hex)) {
                return $id;
            }
        }

        return $this->droneAt($hex);   // a drone holds its tile as firmly as a Champion does
    }

    /** @return list<Event> */
    private function finishTurn(): array
    {
        $events = [new Event('turn_ended', ['player' => $this->activePlayerId(), 'round' => $this->round])];
        array_push($events, ...$this->settleForecasts($this->activePlayerId()));

        if ($winner = $this->checkVictory()) {
            $this->winner = $winner;

            return [...$events, new Event('match_won', ['player' => $winner, 'tiles' => $this->teamTiles($winner), 'team' => $this->rules->teams !== []])];
        }

        $this->players[$this->activePlayerId()]->dugIn = ! $this->hasMoved;
        $this->advanceToNextPlayer();
        if ($this->rules->roundLimit > 0 && $this->round > $this->rules->roundLimit) {
            $this->winner = $this->leaderAtTheLimit();

            return [...$events, new Event('match_won', ['player' => $this->winner, 'tiles' => $this->teamTiles($this->winner), 'limit' => true, 'team' => $this->rules->teams !== []])];
        }

        return [...$events, ...$this->beginTurn()];
    }

    /**
     * A player leaves the match for good: their Champion, drones, traps and territory come off the board, and the others play on
     * (the last one standing wins). Allowed at any time, on or off their turn, even in the middle of a card or a Power Struggle.
     *
     * @return list<Event>
     */
    public function quit(int $player): array
    {
        if ($this->isFinished()) {
            throw new RuleViolation('The match is over.');
        }
        $p = $this->players[$player] ?? throw new RuleViolation('You are not in this match.');
        if ($p->eliminated) {
            throw new RuleViolation('You are already out of this match.');
        }
        $events = [new Event('player_quit', ['player' => $player])];

        // a card that was aimed at them, played by them, or a struggle they are in, is dropped; a window they were only one of the
        // responders in carries on without them
        if ($this->pending !== null) {
            $struggle = $this->pending['struggle'] ?? null;
            $involved = $this->pending['source'] === $player || ($this->pending['target_player'] ?? null) === $player
                || ($struggle !== null && in_array($player, [$struggle['attacker'], $struggle['defender']], true));
            if ($involved) {
                $this->pending = null;
            } elseif (in_array($player, $this->pending['responders'], true)) {
                $waitingOnThem = $this->reactionResponder() === $player;
                $position = array_search($player, $this->pending['responders'], true);
                array_splice($this->pending['responders'], $position, 1);
                if ($position < $this->pending['index']) {
                    $this->pending['index']--;
                }
                if ($waitingOnThem) {
                    // the next responder moves up into their place, or the card resolves if there is none
                    array_push($events, ...($this->pending['index'] < count($this->pending['responders']) ? [$this->windowEvent()] : $this->resolvePending()));
                }
            }
        }

        foreach ($this->board->ownedBy($player) as $hex) {
            $this->board->neutralize($hex);
        }
        foreach (array_keys($this->board->trapsOf($player)) as $key) {
            $this->board->removeTrap(Hex::fromKey($key));
        }
        $p->hex = null;
        $p->drones = [];
        $p->health = 0;
        $p->eliminated = true;
        $events[] = new Event('player_eliminated', ['player' => $player, 'quit' => true]);

        if ($this->isFinished()) {
            return $events;
        }
        if ($player === $this->activePlayerId() && $this->pending === null) {
            return [...$events, ...$this->finishTurn()];
        }
        if ($winner = $this->checkVictory()) {
            $this->winner = $winner;
            $events[] = new Event('match_won', ['player' => $winner, 'tiles' => $this->teamTiles($winner), 'team' => $this->rules->teams !== [], 'quit' => true]);
        }

        return $events;
    }

    /** Nobody who plays the rest is left to play it (everyone human has quit): the match ends as it would at the time limit. @return list<Event> */
    public function endAtLeader(): array
    {
        if ($this->isFinished()) {
            return [];
        }
        $this->pending = null;
        $this->winner = $this->leaderAtTheLimit();

        return [new Event('match_won', ['player' => $this->winner, 'tiles' => $this->teamTiles($this->winner), 'limit' => true, 'team' => $this->rules->teams !== []])];
    }

    /** Time is up: most tiles, then most Health, then whoever played last. */
    private function leaderAtTheLimit(): int
    {
        $alive = array_values(array_filter($this->order, fn (int $id) => ! $this->players[$id]->eliminated)) ?: $this->order;   // everyone fell: judge them all
        usort($alive, fn (int $a, int $b) => [$this->teamTiles($b), $this->players[$b]->health, array_search($b, $this->order, true)]
            <=> [$this->teamTiles($a), $this->players[$a]->health, array_search($a, $this->order, true)]);

        return $alive[0];
    }

    /** The Overload: late in a match the player with the fewest tiles takes damage, so holding back stops paying. @return list<Event> */
    private function overload(int $id): array
    {
        $from = $this->rules->overloadFromRound;
        $p = $this->players[$id];
        if ($from <= 0 || $this->round < $from || ! $p->isAlive()) {
            return [];
        }
        $mine = $this->teamTiles($id);
        foreach ($this->players as $oid => $o) {
            if ($oid !== $id && ! $this->areAllies($id, $oid) && ! $o->eliminated && $this->teamTiles($oid) <= $mine) {
                return [];   // only a player strictly behind everyone is hit
            }
        }
        $damage = $this->round >= $from + 10 ? 2 : 1;

        return [new Event('overload', ['player' => $id, 'amount' => $damage]), ...$this->dealDamage($id, $damage, endsTurn: false)];   // their turn is only starting: they come back (or not) in beginTurn
    }

    private function checkVictory(): ?int
    {
        $alive = array_values(array_filter($this->order, fn (int $id) => ! $this->players[$id]->eliminated));
        if (count($alive) === 1) {
            return $alive[0];
        }
        if ($this->rules->teams !== [] && count(array_unique(array_map(fn (int $id) => $this->rules->teams[$id] ?? -$id, $alive))) === 1) {
            return $alive[0];   // only one team is left standing
        }

        $needed = $this->rules->tilesToWin($this->board->claimableCount());
        $best = null;
        $bestCount = 0;
        // the player who just finished is checked first, so they win a tie
        $active = $this->activePlayerId();
        $ordered = in_array($active, $alive, true) ? [$active, ...array_diff($alive, [$active])] : $alive;
        foreach ($ordered as $id) {
            $count = $this->teamTiles($id);
            if ($count >= $needed && $count > $bestCount) {
                $best = $id;
                $bestCount = $count;
            }
        }

        return $best;
    }

    private function advanceToNextPlayer(): void
    {
        $n = count($this->order);
        for ($i = 0; $i < $n; $i++) {
            $this->activeIndex = ($this->activeIndex + 1) % $n;
            if ($this->activeIndex === 0) {
                $this->round++;
            }
            if (! $this->players[$this->activePlayerId()]->eliminated) {
                return;
            }
        }
    }

    /** @return list<Event> Refresh: gain Energy, and a defeated Champion must come back first. */
    private function beginTurn(): array
    {
        $id = $this->activePlayerId();
        $p = $this->players[$id];
        $this->moved = 0;
        $this->hasMoved = false;
        $this->builtThisTurn = false;
        $this->bonusMovement = 0;
        $this->gravityUsed = false;
        $this->bonusRange = 0;
        $p->skipMoveThisTurn = $p->rooted;   // rooted by a card on someone's turn: no walking this turn
        $p->rooted = false;
        $p->ward = 0;
        $p->pitched = 0;
        $p->bonusPitch = 0;
        $p->spy = [];   // what you saw of their hand was for the turn you looked
        $p->cloaked = false;
        $p->veiled = false;
        $this->turn = ['cards' => 0, 'attacks' => 0];
        $p->sigActionUsed = false;
        foreach ($this->players as $other) {
            $other->sigReactionUsed = false;
            $other->sigReactionRest = max(0, $other->sigReactionRest - 1);
            $other->pitchedOffTurn = 0; // a new turn: everyone gets their pitch for answering it back
            $other->silenced = false;   // a silence lasts for the turn it was cast in
        }
        $firstTurn = $p->turnsTaken === 0;

        $gained = (! $firstTurn || $this->rules->firstTurnGainsEnergy)
            ? $this->gainEnergy($id, $this->rules->energyPerTurn)
            : 0;
        $p->turnsTaken++;

        // equipment that grows by itself, mining income, and Energy that was put out to work
        foreach ($p->equipment as &$e) {
            $def = $this->registry->card($e['card'])->equipment;
            unset($e['cashed']);   // each item may be cashed in once a turn
            if (($def['auto_charge'] ?? 0) > 0) {
                $e['charge'] = min(($def['cash_in']['cost'] ?? 99) + 2, $e['charge'] + $def['auto_charge']);
            }
        }
        unset($e);
        $gained += $this->gainEnergy($id, $this->passive($id, 'income'));
        foreach ($p->deferred as $i => &$d) {
            if (--$d['turns'] <= 0) {
                $gained += $this->gainEnergy($id, $d['amount']);
                unset($p->deferred[$i]);
            }
        }
        unset($d);
        $p->deferred = array_values($p->deferred);

        $gained += $this->gainEnergy($id, $this->depotIncome($id));

        // owning the Reactor Core pays a little Energy each turn
        foreach ($this->board->tilesOf(Terrain::ReactorCore) as $core) {
            if ($this->board->ownerOf($core) === $id) {
                $gained += $this->gainEnergy($id, $this->rules->reactorEnergy);
            }
        }

        $events = [new Event('turn_started', ['player' => $id, 'round' => $this->round, 'energy' => $p->energy, 'energy_gained' => $gained])];
        if ($this->rules->veteranFromRound > 0 && $this->round >= $this->rules->veteranFromRound && ! $p->veteran && $p->stats->veteran !== null) {
            $p->veteran = true;
            $healed = min($p->stats->veteran['heal'] ?? 0, max(0, $p->stats->health - $p->health));
            $p->health += $p->isAlive() ? $healed : 0;
            $events[] = new Event('veteran', ['player' => $id, 'name' => $p->stats->veteran['name'], 'text' => $p->stats->veteran['text'], 'healed' => $healed]);
        }
        if (! $firstTurn || $this->rules->firstTurnDraws) {
            array_push($events, ...$this->drawCards($id, max(0, $this->maxHandSize($id) - count($p->deck->hand))));
        }
        $p->handCut = 0;
        array_push($events, ...$this->overload($id));
        if ($p->eliminated) {
            return [...$events, ...$this->finishTurn()];   // the Overload took their last tile
        }

        if ($p->isDefeated()) {
            if ($this->respawnOptions($id) === []) {
                // nowhere to return to: the only way this happens is every owned tile being occupied
                $p->eliminated = true;
                $events[] = new Event('player_eliminated', ['player' => $id]);

                return [...$events, ...$this->finishTurn()];
            }
            $this->phase = Phase::Respawn;
        } else {
            $this->phase = Phase::Play;
        }
        $events[] = new Event('phase_changed', ['phase' => $this->phase->value]);

        return $events;
    }

    private function assertActive(int $player, ?Phase $phase = null): void
    {
        if ($this->isFinished()) {
            throw new RuleViolation('The match is over.');
        }
        if (! isset($this->players[$player])) {
            throw new RuleViolation('You are not in this match.');
        }
        if ($player !== $this->activePlayerId()) {
            throw new RuleViolation('It is not your turn.');
        }
        if ($this->pending !== null) {
            throw new RuleViolation('Waiting for a response to the last card.');
        }
        if ($phase !== null && $this->phase !== $phase) {
            throw new RuleViolation("You cannot do that during the {$this->phase->value} phase.");
        }
    }
}
