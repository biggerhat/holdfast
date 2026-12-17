<?php

namespace App\Game\Rules;

use InvalidArgumentException;

/**
 * Every tunable number from the design guide (v0.1 "prototype proposal" values),
 * in one place so playtests change a value here, not engine code.
 */
final readonly class RuleSet
{
    public function __construct(
        public int $startingHand = 5,
        /** At the start of their turn a player draws until they hold this many cards (cards and effects can adjust it per player). */
        public int $maxHandSize = 5,
        public int $startingEnergy = 3,
        /** Every seat after the first in the turn order starts with this much more Energy, to make up for moving second. */
        public int $lateSeatEnergy = 0,
        /** Every seat after the first starts owning this many extra tiles next to its start, nearest the centre first. */
        public int $lateSeatTiles = 2,
        public int $energyPerTurn = 3,
        /** Cards a player may pitch (discard for the Energy printed on them) each turn. */
        public int $pitchesPerTurn = 1,
        /** Cards a player may pitch, to afford a Reaction, during each opponent's turn. */
        public int $pitchesPerOpponentTurn = 1,
        /** Cards each side may pitch into its bid during one Power Struggle (their pitch value counts toward the bid, and they are lost win or lose). */
        public int $struggleCards = 2,
        public int $energyCap = 6,
        /** If false, a player's first turn uses the starting Energy as its allowance instead of adding the per-turn gain. */
        public bool $firstTurnGainsEnergy = false,
        /** If false, a player's first turn does not draw (they already hold their starting hand). */
        public bool $firstTurnDraws = false,
        /** Share of the board's claimable tiles needed to win, as a whole percent. */
        public int $victoryTerritoryPercent = 51,
        public Defeat $defeat = Defeat::RespawnOrEliminate,
        /** On respawn a Champion returns with this fraction of max Health, rounded up. */
        public float $respawnHealthFraction = 0.5,
        /** Each respawn after the first returns with this fraction of the last one's Health (1 = no decay). */
        public float $respawnDecay = 1.0,
        /** Signature Reaction: -1 = never available; 0 = once during every opponent turn; N = then rests for N further rounds after each use. */
        public int $signatureReactionCooldown = 0,
        /** From this round on, each Champion becomes a Veteran at the start of its next turn and gains its veteran perk. 0 is never. */
        public int $veteranFromRound = 8,
        /** Team play (2v2): player id => team. Empty means everyone for themselves. Teammates share the tile count and the win, and cannot hurt each other. @var array<int, int> */
        public array $teams = [],
        /** Most Towers and Depots a player may have standing at once. 0 turns building off. */
        public int $maxStructures = 3,
        public int $towerCost = 2,
        public int $depotCost = 2,
        public int $barricadeCost = 1,
        /** A Champion that cannot pay the tiles a respawn costs (and keep one) is out for good. */
        public bool $respawnNeedsTiles = true,
        /** A Champion whose Nth fall this is stays down for good (0 = no limit). */
        public int $maxDeaths = 0,
        /** The share of its Speed (percent, rounded up, at least 1 unless 0) a Champion has on the turn it returns; cards can add to it. 0 is none. */
        public int $respawnSpeedPct = 50,
        /** Lay out terrain and objectives on the board. Off gives a flat, open map. */
        public bool $terrain = true,
        /** Energy the owner of the Reactor Core gains at the start of their turn. */
        public int $reactorEnergy = 1,
        /** Energy for the first Champion to step on an Energy Well. */
        public int $wellEnergy = 2,
        /** An owned Communications Array shows the owner every enemy trap this close to it. */
        public int $commsRadius = 3,
        /** Damage a Mine deals to the Champion that steps on it. */
        public int $mineDamage = 3,
        /** Tiles a Champion gives up on returning, for each time it has fallen (its first fall costs this many, its second twice that, ...). */
        public int $tilesLostPerDeath = 1,
        /** How many pieces of equipment a Champion can have in play at once. */
        public int $equipmentSlots = 3,
        /** Damage a Champion takes when a push drives it into a wall, a mountain, or another Champion. */
        public int $collisionDamage = 3,
        /** The match ends after this many rounds: most tiles wins (then most Health). 0 means no limit. */
        public int $roundLimit = 35,
        /** From this round on, whoever holds the fewest tiles at the start of their turn takes 1 damage (2 from ten rounds later). 0 turns it off. */
        public int $overloadFromRound = 15,
        /** Radius of the hexagonal board per player count (37 / 61 / 91 hexes). */
        /** Board shape for two-player matches: classic, corridor, ring, ruins, fortress or random (see Maps). */
        public string $map = 'classic',
        /** Seeds the random shape and terrain, so a saved match rebuilds the same board. */
        public int $mapSeed = 0,
        public array $boardRadiusByPlayers = [2 => 3, 3 => 4, 4 => 4, 5 => 5, 6 => 5],
    ) {
        if ($victoryTerritoryPercent < 1 || $victoryTerritoryPercent > 100) {
            throw new InvalidArgumentException('Territory percent must be between 1 and 100.');
        }
        if ($respawnHealthFraction <= 0 || $respawnHealthFraction > 1) {
            throw new InvalidArgumentException('Respawn health fraction must be in (0, 1].');
        }
    }

    /** The guide's prototype baseline, with optional overrides by property name. */
    public static function default(array $overrides = []): self
    {
        if (isset($overrides['defeat']) && is_string($overrides['defeat'])) {
            $overrides['defeat'] = Defeat::from($overrides['defeat']);
        }

        return new self(...$overrides);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $a = get_object_vars($this);
        $a['defeat'] = $this->defeat->value;

        return $a;
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        unset($data['drawPerTurn']); // retired: turns now draw up to the max hand size
        if (isset($data['boardRadiusByPlayers'])) {
            // JSON turns integer keys into strings
            $data['boardRadiusByPlayers'] = array_combine(array_map('intval', array_keys($data['boardRadiusByPlayers'])), array_values($data['boardRadiusByPlayers']));
        }

        if (isset($data['teams'])) {
            $data['teams'] = array_combine(array_map('intval', array_keys($data['teams'])), array_values($data['teams']));
        }

        return self::default($data);
    }

    public function boardRadiusFor(int $players): int
    {
        return $this->boardRadiusByPlayers[$players]
            ?? throw new InvalidArgumentException("No board size for {$players} players (2-6 supported).");
    }

    /** Tiles needed to win on a board with $claimable claimable tiles. 51% of 61 is 31. */
    public function tilesToWin(int $claimable): int
    {
        return (int) ceil($claimable * $this->victoryTerritoryPercent / 100);
    }

    public function respawnHealth(int $maxHealth, int $deaths = 1): int
    {
        return max(1, (int) ceil($maxHealth * $this->respawnHealthFraction * ($this->respawnDecay ** max(0, $deaths - 1))));
    }
}
