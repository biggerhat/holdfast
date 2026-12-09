<?php

namespace App\Game\Engine;

use App\Game\Cards\Deck;
use App\Game\Hex\Hex;

final class PlayerState
{
    public int $energy;

    public int $health;

    /** Where the Champion stands; null while defeated and waiting to respawn. */
    public ?Hex $hex;

    public bool $eliminated = false;

    /** Set on respawn: the Champion cannot Move on the turn it returns. */
    public bool $skipMoveThisTurn = false;

    public int $turnsTaken = 0;

    /** Has earned the Champion's veteran perk (see RuleSet::veteranFromRound). */
    public bool $veteran = false;

    /** Added to the RuleSet's max hand size; the hook for cards, items and Champions that change it. */
    public int $handSizeBonus = 0;

    /** Times this Champion has been defeated. */
    public int $deaths = 0;

    /** Cards pitched so far this turn. */
    public int $pitched = 0;

    /** Cards pitched during the current opponent's turn, to afford a Reaction. */
    public int $pitchedOffTurn = 0;

    /** Signature Action used this turn / signature Reaction used during this opponent turn. */
    public bool $sigActionUsed = false;

    public bool $sigReactionUsed = false;

    /** Turns still to pass before the signature Reaction is ready again (the cooldown rule). */
    public int $sigReactionRest = 0;

    /** How many cards from the top of the draw pile this player is allowed to see (set by Foresight, used up as they are drawn). */
    public int $peek = 0;

    /** Rooted by a card: cannot Move on their next turn. */
    public bool $rooted = false;

    /** The Swarmkeeper's drones: hex keys of the tiles they hover over. @var list<string> */
    public array $drones = [];

    /** Silenced by a card: cannot play Reactions for the rest of the active player's turn. */
    public bool $silenced = false;

    /** Energy on its way: each entry arrives at the start of the owner's turn when its countdown ends. @var list<array{turns: int, amount: int}> */
    public array $deferred = [];

    /** Energy paid to whoever next damages this Champion (Galaxy Entertainment bounties). */
    public int $bounty = 0;

    /** Ghost Operator: cannot be targeted from more than 1 hex away, until the start of its next turn. */
    public bool $cloaked = false;

    /** Ghost Operator: others cannot see this player's hand size or discard pile, until the start of its next turn. */
    public bool $veiled = false;

    /** Celebrity General: reputation, spent by its finishing cards. */
    public int $renown = 0;

    /** Draws this many fewer cards at the start of its next turn. */
    public int $handCut = 0;

    /** Machine Oracle: a public prediction about the next opponent's turn. @var ?array{kind: string, draw: int, heal: int, damage: int} */
    public ?array $forecast = null;

    /** Ended its last turn without moving (a Juggernaut stays dug in through the enemy turn). */
    public bool $dugIn = false;

    /** Seats whose hands this player can see until the start of their next turn (set by Reveal). @var list<int> */
    public array $spy = [];

    /** Extra cards this player may pitch this turn. */
    public int $bonusPitch = 0;

    /** Damage from cards this Champion will soak up before it is hurt, until the start of its next turn. */
    public int $ward = 0;

    /**
     * Equipment in play, in the order it was played. Public to everyone.
     *
     * @var list<array{instance: int, card: string, charge: int}>
     */
    public array $equipment = [];

    public function __construct(
        public readonly int $id,
        public readonly ChampionStats $stats,
        public readonly Hex $startHex,
        int $energy,
        public readonly Deck $deck = new Deck,
    ) {
        $this->energy = $energy;
        $this->health = $stats->health;
        $this->hex = $startHex;
    }

    public function __clone()
    {
        $this->deck = clone $this->deck;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'stats' => $this->stats->toArray(),
            'start' => $this->startHex->key(),
            'energy' => $this->energy, 'health' => $this->health, 'hex' => $this->hex?->key(),
            'eliminated' => $this->eliminated, 'skip_move' => $this->skipMoveThisTurn, 'turns_taken' => $this->turnsTaken, 'veteran' => $this->veteran, 'hand_size_bonus' => $this->handSizeBonus, 'deaths' => $this->deaths, 'pitched' => $this->pitched, 'pitched_off_turn' => $this->pitchedOffTurn, 'sig_action_used' => $this->sigActionUsed, 'sig_reaction_used' => $this->sigReactionUsed, 'sig_reaction_rest' => $this->sigReactionRest, 'peek' => $this->peek, 'silenced' => $this->silenced, 'deferred' => $this->deferred, 'bounty' => $this->bounty, 'cloaked' => $this->cloaked, 'veiled' => $this->veiled, 'renown' => $this->renown, 'hand_cut' => $this->handCut, 'forecast' => $this->forecast, 'dug_in' => $this->dugIn, 'drones' => $this->drones, 'spy' => $this->spy, 'bonus_pitch' => $this->bonusPitch, 'rooted' => $this->rooted, 'ward' => $this->ward, 'equipment' => $this->equipment,
            'deck' => $this->deck->toArray(),
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d): self
    {
        $p = new self($d['id'], ChampionStats::fromArray($d['stats']), Hex::fromKey($d['start']), $d['energy'], Deck::fromArray($d['deck']));
        $p->health = $d['health'];
        $p->hex = $d['hex'] === null ? null : Hex::fromKey($d['hex']);
        $p->eliminated = $d['eliminated'];
        $p->peek = $d['peek'] ?? 0;
        $p->rooted = $d['rooted'] ?? false;
        $p->silenced = $d['silenced'] ?? false;
        $p->deferred = $d['deferred'] ?? [];
        $p->bounty = $d['bounty'] ?? 0;
        $p->cloaked = $d['cloaked'] ?? false;
        $p->veiled = $d['veiled'] ?? false;
        $p->renown = $d['renown'] ?? 0;
        $p->handCut = $d['hand_cut'] ?? 0;
        $p->forecast = $d['forecast'] ?? null;
        $p->dugIn = $d['dug_in'] ?? false;
        $p->drones = $d['drones'] ?? [];
        $p->spy = $d['spy'] ?? [];
        $p->bonusPitch = $d['bonus_pitch'] ?? 0;
        $p->ward = $d['ward'] ?? 0;
        $p->skipMoveThisTurn = $d['skip_move'];
        $p->turnsTaken = $d['turns_taken'];
        $p->veteran = $d['veteran'] ?? false;
        $p->handSizeBonus = $d['hand_size_bonus'] ?? 0;
        $p->deaths = $d['deaths'] ?? 0;
        $p->pitched = $d['pitched'] ?? 0;
        $p->pitchedOffTurn = $d['pitched_off_turn'] ?? 0;
        $p->sigActionUsed = $d['sig_action_used'] ?? false;
        $p->sigReactionUsed = $d['sig_reaction_used'] ?? false;
        $p->sigReactionRest = $d['sig_reaction_rest'] ?? 0;
        $p->equipment = $d['equipment'] ?? [];

        return $p;
    }

    public function isDefeated(): bool
    {
        return $this->hex === null && ! $this->eliminated;
    }

    public function isAlive(): bool
    {
        return $this->hex !== null;
    }
}
