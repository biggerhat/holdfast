<?php

use App\Game\Cards\Deck;
use Random\Engine\Mt19937;
use Random\Randomizer;

function rng(int $seed = 1): Randomizer
{
    return new Randomizer(new Mt19937($seed));
}

it('draws from the top into the hand', function () {
    $d = Deck::fromDefinitions(['a', 'b', 'c', 'd']);
    ['drawn' => $drawn] = $d->draw(2, rng());
    expect($drawn)->toBe([1, 2])->and($d->hand)->toBe([1, 2])->and($d->draw)->toBe([3, 4]);
});

it('shuffles deterministically for a seed and keeps every card', function () {
    $a = Deck::fromDefinitions(range(1, 30));
    $b = Deck::fromDefinitions(range(1, 30));
    $a->shuffleDraw(rng(5));
    $b->shuffleDraw(rng(5));
    expect($a->draw)->toBe($b->draw)->and($a->draw)->not->toBe(range(1, 30))->and(collect($a->draw)->sort()->values()->all())->toBe(range(1, 30));
});

it('reshuffles the discard pile when the draw pile runs out, leaving hand and removed cards alone', function () {
    $d = Deck::fromDefinitions(['a', 'b', 'c', 'd', 'e']);
    $d->draw(5, rng());
    $d->discardFromHand(1);
    $d->discardFromHand(2);
    $d->removeFromHand(3);
    expect($d->draw)->toBe([])->and($d->hand)->toBe([4, 5]);

    ['drawn' => $drawn, 'reshuffled' => $re] = $d->draw(1, rng());
    expect($re)->toBeTrue()->and($drawn)->toHaveCount(1)->and($d->hand)->toHaveCount(3)
        ->and($d->removed)->toBe([3])->and($d->discard)->toBe([])
        ->and(collect($d->draw)->merge($d->hand)->sort()->values()->all())->toBe([1, 2, 4, 5]); // never card 3
});

it('draws fewer cards when nothing is left, without error', function () {
    $d = Deck::fromDefinitions(['a']);
    expect($d->draw(3, rng())['drawn'])->toHaveCount(1)->and($d->draw(1, rng())['drawn'])->toBe([]);
});

it('refuses to move a card that is not in hand', fn () => Deck::fromDefinitions(['a'])->discardFromHand(1))->throws(InvalidArgumentException::class);
