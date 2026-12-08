<?php

use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

// Shared by the engine tests. Loaded from tests/Pest.php so any test file can run on its own.

/**
 * A match where each player's hand is exactly the named cards (instance ids 1..n, in order),
 * player 1 is in the Play phase with plenty of Energy, and everyone else has 4.
 *
 * @param  array<int, list<string>>  $hands  by player id
 */
function rtable(array $hands, int $players = 2, bool $terrain = false): GameMatch
{
    $registry = CardRegistry::default();
    $ids = range(1, $players);
    $decks = [];
    foreach ($ids as $id) {
        $decks[$id] = Deck::fromDefinitions([...($hands[$id] ?? []), ...array_fill(0, 20, 'energy-strike')]);
    }
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => $terrain, 'lateSeatTiles' => 0, 'respawnNeedsTiles' => false, 'freeMovement' => false]), $ids, [], $decks, $registry, new Randomizer(new Mt19937(1)));
    if ($terrain) {
        foreach ($m->board->grid->cells() as $h) {
            if ($h->distanceTo(new Hex(0, 0)) === 2 && min(abs($h->q), abs($h->r), abs($h->s())) === 1) {
                $m->board->setTerrain($h, Terrain::Mountain);   // the generated map no longer has bare rock; these tests need some
            }
            if ($h->distanceTo(new Hex(0, 0)) === 2) {
                foreach ($h->neighbors() as $n) {
                    $m->board->grid->contains($n) && $m->board->removeWall($h, $n);   // and the walls round the core would hide what they test
                }
            }
        }
    }
    foreach ($ids as $id) {
        $deck = $m->players[$id]->deck;
        $n = count($hands[$id] ?? []);
        $deck->draw = array_values(array_diff(array_keys($deck->cards), range(1, max(1, $n))));
        $deck->hand = $n === 0 ? [] : range(1, $n);
        if ($n === 0) {
            $deck->draw = array_keys($deck->cards);
        }
    }
    $m->gainEnergy(1, 10);
    $m->endMovePhase(1);

    return $m;
}

function rtypes(array $events): array
{
    return array_map(fn ($e) => $e->type, $events);
}

/** Player 1 strikes player 2 (adjacent) with Energy Strike for 3. */
function strike(GameMatch $m): array
{
    $m->players[2]->hex = new Hex(2, 0);

    return $m->playCard(1, 1, new CardTarget(player: 2));
}
