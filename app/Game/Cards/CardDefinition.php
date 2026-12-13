<?php

namespace App\Game\Cards;

use InvalidArgumentException;

final readonly class CardDefinition
{
    /** @param  list<array<string, mixed>>  $effects */
    public function __construct(
        public string $id,
        public string $name,
        public CardType $type,
        public int $cost,
        public ContestClass $contest,
        public TargetKind $target,
        public array $effects,
        public string $text,
        /** Targeting range; null means the Champion's own attack range. */
        public ?int $range = null,
        public ?string $subtype = null,
        /** What a Reaction responds to: 'damaged' (a card will damage you) or 'targeted' (a card will affect you). */
        public ?string $trigger = null,
        /** Contest classes a Reaction may answer; null means any. */
        public ?array $answers = null,
        /**
         * What winning a Power Struggle over this card adds to it. Only cards that can start one have this.
         *
         * @var ?array{attacker_wins: list<array<string, mixed>>, defender_wins: list<array<string, mixed>>}
         */
        public ?array $struggle = null,
        /**
         * Equipment only: what it does while in play, and what charge can be cashed in for.
         *
         * @var ?array{passive: list<array{stat: string, amount: int}>, cash_in: ?array{cost: int, effects: list<array<string, mixed>>, consume: bool}}
         */
        public ?array $equipment = null,
        /** Energy gained by pitching this card (discarding it from hand on your turn). 0 means it cannot be pitched. */
        public int $pitch = 0,
        /** No response window opens for this card: its target cannot answer it. */
        public bool $unblockable = false,
        /** Range and line of sight may be measured from any of your drones as well as from your Champion. */
        public bool $fromDrone = false,
        /** The card is aimed at one of your own drones (it must be a tile card): the drone is the thing it works through. */
        public bool $droneTarget = false,
        /** Played face down: everyone is told a card was played, not which. */
        public bool $covert = false,
        /** The card ignores walls: it can be aimed across them, and an area effect spreads through them. Mountains still block it. */
        public bool $pierce = false,
        /**
         * Spoils, pitched into a Power Struggle bid that wins, what the winner gets for it (draw, gain_energy or heal).
         *
         * @var ?array{type: string, amount: int}
         */
        public ?array $struggleWin = null,
        /** Once the card has resolved, the player's turn is over: no more cards, no more walking. */
        public bool $endsTurn = false,
        /** A line of story (docs/LORE.md). Not in toArray(): the reference pages add it, so a match's payload stays small. */
        public ?string $flavor = null,
    ) {}

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d): self
    {
        $id = $d['id'] ?? throw new InvalidArgumentException('A card needs an id.');
        $type = CardType::tryFrom($d['type'] ?? '') ?? throw new InvalidArgumentException("Card {$id}: unknown type.");
        $target = TargetKind::tryFrom($d['target'] ?? 'none') ?? throw new InvalidArgumentException("Card {$id}: unknown target.");
        $contest = ContestClass::tryFrom($d['contest'] ?? 'uncontested') ?? throw new InvalidArgumentException("Card {$id}: unknown contest class.");
        $cost = $d['cost'] ?? throw new InvalidArgumentException("Card {$id}: needs a cost.");
        if (! is_int($cost) || $cost < 0) {
            throw new InvalidArgumentException("Card {$id}: cost must be a non-negative integer.");
        }
        $pitch = $d['pitch'] ?? 0;
        if (! is_int($pitch) || $pitch < 0 || $pitch > 3) {
            throw new InvalidArgumentException("Card {$id}: pitch must be an integer from 0 to 3.");
        }
        $effects = $d['effects'] ?? [];
        $equipment = null;
        if (($d['subtype'] ?? null) === 'equipment') {
            if ($type !== CardType::Item || $target !== TargetKind::None) {
                throw new InvalidArgumentException("Card {$id}: equipment is an Item with no target.");
            }
            $equipment = EffectResolver::validateEquipment($id, $d['equipment'] ?? null);
            $effects = [['type' => 'equip']];
        }
        if ($effects === []) {
            throw new InvalidArgumentException("Card {$id}: an {$type->value} needs at least one effect.");
        }
        if ($type === CardType::Reaction) {
            if (! in_array($d['trigger'] ?? null, ['damaged', 'targeted'], true)) {
                throw new InvalidArgumentException("Card {$id}: a reaction needs a trigger of 'damaged' or 'targeted'.");
            }
            foreach ($effects as $effect) {
                EffectResolver::validateReaction($id, $effect);
            }
            foreach ($d['answers'] ?? [] as $class) {
                ContestClass::tryFrom($class) ?? throw new InvalidArgumentException("Card {$id}: unknown contest class '{$class}' in answers.");
            }
        } elseif ($equipment === null) {
            foreach ($effects as $effect) {
                EffectResolver::validate($id, $effect, $target);
            }
        }

        $struggle = $d['struggle'] ?? null;
        $canStruggle = $contest !== ContestClass::Uncontested;
        if ($canStruggle && $target !== TargetKind::Enemy) {
            throw new InvalidArgumentException("Card {$id}: only a card aimed at an enemy can be contested.");
        }
        if ($canStruggle && $type === CardType::Reaction) {
            throw new InvalidArgumentException("Card {$id}: a Reaction cannot start a Power Struggle.");
        }
        if ($canStruggle && ! is_array($struggle)) {
            throw new InvalidArgumentException("Card {$id}: a {$contest->value} card needs a 'struggle' section saying what winning gives.");
        }
        if (! $canStruggle && $struggle !== null) {
            throw new InvalidArgumentException("Card {$id}: an uncontested card cannot have a 'struggle' section.");
        }
        if ($canStruggle) {
            foreach (['attacker_wins', 'defender_wins'] as $side) {
                if (! isset($struggle[$side]) || ! is_array($struggle[$side])) {
                    throw new InvalidArgumentException("Card {$id}: struggle needs '{$side}'.");
                }
                foreach ($struggle[$side] as $prize) {
                    EffectResolver::validatePrize($id, $prize);
                }
            }
        }

        return new self($id, $d['name'] ?? $id, $type, $cost, $contest, $target, $effects, $d['text'] ?? '', $d['range'] ?? null, $d['subtype'] ?? null, $d['trigger'] ?? null, $d['answers'] ?? null, $struggle, $equipment, $pitch, (bool) ($d['unblockable'] ?? false), (bool) ($d['from_drone'] ?? false), (bool) ($d['drone_target'] ?? false), (bool) ($d['covert'] ?? false), (bool) ($d['pierce'] ?? false), self::clause($id, $d['struggle_win'] ?? null), (bool) ($d['ends_turn'] ?? false), isset($d['flavor']) ? (string) $d['flavor'] : null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'type' => $this->type->value, 'subtype' => $this->subtype,
            'cost' => $this->cost, 'contest' => $this->contest->value, 'target' => $this->target->value,
            'range' => $this->range, 'text' => $this->text, 'trigger' => $this->trigger, 'answers' => $this->answers, 'struggle' => $this->struggle, 'equipment' => $this->equipment, 'pitch' => $this->pitch, 'unblockable' => $this->unblockable, 'from_drone' => $this->fromDrone, 'drone_target' => $this->droneTarget, 'covert' => $this->covert, 'pierce' => $this->pierce, 'struggle_win' => $this->struggleWin, 'ends_turn' => $this->endsTurn, 'effect_types' => array_column($this->effects, 'type'),
        ];
    }

    /** @return ?array{type: string, amount: int} */
    private static function clause(string $id, mixed $c): ?array
    {
        if ($c === null) {
            return null;
        }
        if (! is_array($c) || ! in_array($c['type'] ?? null, ['draw', 'gain_energy', 'heal'], true) || ! is_int($c['amount'] ?? null) || $c['amount'] < 1) {
            throw new InvalidArgumentException("Card {$id}: struggle_win needs a type (draw, gain_energy or heal) and a positive amount.");
        }

        return ['type' => $c['type'], 'amount' => $c['amount']];
    }
}
