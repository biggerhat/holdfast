<?php

namespace App\Game\Cards;

use InvalidArgumentException;
use Random\Randomizer;

/**
 * One player's cards and where each one is. Every physical card has an instance id
 * (unique within the deck), mapped to its definition id. The top of the draw pile is index 0.
 */
final class Deck
{
    /** @var array<int, string> instance id => card definition id */
    public array $cards = [];

    /** @var list<int> */
    public array $draw = [];

    /** @var list<int> */
    public array $hand = [];

    /** @var list<int> */
    public array $discard = [];

    /** @var list<int> Exhausted: never returns through a normal reshuffle. */
    public array $removed = [];

    /** @param  list<string>  $definitionIds */
    public static function fromDefinitions(array $definitionIds): self
    {
        $deck = new self;
        foreach (array_values($definitionIds) as $i => $defId) {
            $deck->cards[$i + 1] = $defId;
            $deck->draw[] = $i + 1;
        }

        return $deck;
    }

    public function shuffleDraw(Randomizer $rng): void
    {
        $this->draw = $rng->shuffleArray($this->draw);
    }

    /**
     * Draw up to $n cards into the hand. If the draw pile runs out, the discard pile is
     * shuffled into a new one (the hand and removed cards are left alone).
     *
     * @return array{drawn: list<int>, reshuffled: bool}
     */
    public function draw(int $n, Randomizer $rng): array
    {
        $drawn = [];
        $reshuffled = false;
        for ($i = 0; $i < $n; $i++) {
            if ($this->draw === [] && $this->discard !== []) {
                $this->draw = $rng->shuffleArray($this->discard);
                $this->discard = [];
                $reshuffled = true;
            }
            if ($this->draw === []) {
                break;
            }
            $card = array_shift($this->draw);
            $this->hand[] = $card;
            $drawn[] = $card;
        }

        return ['drawn' => $drawn, 'reshuffled' => $reshuffled];
    }

    /**
     * Put the most recently discarded cards back into the hand, never $except (the card doing the recalling).
     *
     * @return list<int> the instances recalled, newest first
     */
    public function recall(int $n, ?int $except = null): array
    {
        $got = [];
        for ($i = count($this->discard) - 1; $i >= 0 && count($got) < $n; $i--) {
            if ($this->discard[$i] === $except) {
                continue;
            }
            $got[] = $this->discard[$i];
            unset($this->discard[$i]);
        }
        $this->discard = array_values($this->discard);
        array_push($this->hand, ...$got);

        return $got;
    }

    /**
     * Shuffle the discard pile (less $except) into the draw pile.
     *
     * @return int how many cards were shuffled in
     */
    public function recycle(Randomizer $rng, ?int $except = null): int
    {
        $moved = array_values(array_filter($this->discard, fn (int $i) => $i !== $except));
        $this->discard = array_values(array_filter($this->discard, fn (int $i) => $i === $except));
        $this->draw = $rng->shuffleArray([...$this->draw, ...$moved]);

        return count($moved);
    }

    public function inHand(int $instance): bool
    {
        return in_array($instance, $this->hand, true);
    }

    public function definitionId(int $instance): string
    {
        return $this->cards[$instance] ?? throw new InvalidArgumentException("No card {$instance} in this deck.");
    }

    public function discardFromHand(int $instance): void
    {
        $this->takeFromHand($instance);
        $this->discard[] = $instance;
    }

    /** A card leaves the hand to sit in play (the player's equipment list holds it from here). */
    public function takeIntoPlay(int $instance): void
    {
        $this->takeFromHand($instance);
    }

    /** A card that was in play (equipment) goes to the discard pile. */
    public function discardInPlay(int $instance): void
    {
        $this->discard[] = $instance;
    }

    public function removeFromHand(int $instance): void
    {
        $this->takeFromHand($instance);
        $this->removed[] = $instance;
    }

    public function total(): int
    {
        return count($this->cards);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['cards' => $this->cards, 'draw' => $this->draw, 'hand' => $this->hand, 'discard' => $this->discard, 'removed' => $this->removed];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d): self
    {
        $deck = new self;
        $deck->cards = array_combine(array_map('intval', array_keys($d['cards'])), array_values($d['cards']));
        $deck->draw = array_map('intval', $d['draw']);
        $deck->hand = array_map('intval', $d['hand']);
        $deck->discard = array_map('intval', $d['discard']);
        $deck->removed = array_map('intval', $d['removed']);

        return $deck;
    }

    private function takeFromHand(int $instance): void
    {
        $i = array_search($instance, $this->hand, true);
        if ($i === false) {
            throw new InvalidArgumentException("Card {$instance} is not in hand.");
        }
        array_splice($this->hand, $i, 1);
    }
}
