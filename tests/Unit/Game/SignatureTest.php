<?php

use App\Game\Board\Terrain;
use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\Phase;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Two real Champions, empty hands, terrain optional; player 1 in the Play phase with plenty of Energy. */
function sigTable(string $one, string $two, bool $terrain = false): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => $terrain]), [1, 2], [1 => $r->championStats($one), 2 => $r->championStats($two)], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
    $m->players[1]->deck->hand = [];
    $m->players[2]->deck->hand = [];
    $m->gainEnergy(1, 10);
    $m->gainEnergy(2, 10);
    $m->players[1]->hex = new Hex(1, 0);
    $m->players[2]->hex = new Hex(2, 0);
    $m->endMovePhase(1);

    return $m;
}

it('gives each Champion its own signature Action and Reaction and passive', function () {
    $r = CardRegistry::default();
    $sigs = [];
    foreach ($r->componentIds('champions') as $id) {
        $s = $r->championStats($id);
        expect($s->signatureAction)->not->toBeNull()->and($s->signatureReaction)->not->toBeNull()->and($s->passiveName)->not->toBeNull();
        $sigs[] = $s->signatureAction;
        $sigs[] = $s->signatureReaction;
    }
    expect(array_unique($sigs))->toHaveCount(count($sigs));   // unique per Champion
});

it('keeps signature cards out of the deck and on top of it', function () {
    $r = CardRegistry::default();
    foreach ($r->componentIds('champions') as $id) {
        $s = $r->championStats($id);
        $deck = $r->buildDeck($id, 'commander', 'ironclad-industries');
        expect($deck->total())->toBe(60)->and(array_values($deck->cards))->not->toContain($s->signatureAction)->not->toContain($s->signatureReaction);
    }
});

it('plays the signature Action from the sheet, once a turn, without touching the hand', function () {
    $m = sigTable('warden', 'shade');
    $hp = $m->players[2]->health;
    expect($m->cardOptions(1, GameMatch::SIGNATURE_ACTION)['playable'])->toBeTrue();
    $events = $m->playCard(1, GameMatch::SIGNATURE_ACTION);
    $m->pending !== null && $m->passReaction(2);
    expect($hp - $m->players[2]->health)->toBe(4)->and($m->players[1]->deck->discard)->toBe([])
        ->and($m->cardOptions(1, GameMatch::SIGNATURE_ACTION)['reason'])->toBe('Already used this turn.')
        ->and(fn () => $m->playCard(1, GameMatch::SIGNATURE_ACTION))->toThrow(RuleViolation::class, 'Already used');
    $m->endTurn(1);
    $m->endTurn(2);
    $m->endMovePhase(1);
    expect($m->cardOptions(1, GameMatch::SIGNATURE_ACTION)['playable'])->toBeTrue();   // back next turn
});

it('answers with the signature Reaction once per opponent turn', function () {
    $m = sigTable('shade', 'warden');
    $m->players[1]->deck->hand = [1];
    $m->players[1]->deck->cards = [1 => 'energy-strike'] + $m->players[1]->deck->cards;
    $m->playCard(1, 1, new CardTarget(player: 2));
    expect($m->cardOptions(2, GameMatch::SIGNATURE_REACTION)['playable'])->toBeTrue();
    $hp = $m->players[2]->health;
    $m->react(2, GameMatch::SIGNATURE_REACTION);
    expect($hp - $m->players[2]->health)->toBe(0)   // Hold Fast: 4 off a 3-damage Energy Strike
        ->and($m->players[2]->sigReactionUsed)->toBeTrue()->and($m->players[2]->deck->discard)->toBe([]);
});

it('limits the signature Reaction to once per opponent turn, and resets it on the next', function () {
    $m = sigTable('shade', 'warden');
    $m->players[2]->sigReactionUsed = true;
    expect($m->cardOptions(2, GameMatch::SIGNATURE_REACTION)['reason'])->not->toBeNull();
    $m->endTurn(1);
    $m->endTurn(2);
    expect($m->players[2]->sigReactionUsed)->toBeFalse();
});

it('saves and reloads signatures and their usage', function () {
    $m = sigTable('marksman', 'shade');
    $m->players[1]->sigActionUsed = true;
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->players[1]->stats->signatureAction)->toBe('called-shot')->and($copy->players[1]->sigActionUsed)->toBeTrue()
        ->and($copy->players[1]->stats->perks)->toBe(['steady_aim']);
});

describe('passives', function () {
    it('Steady Aim adds 1 Range only on a turn the Marksman has not moved', function () {
        $m = sigTable('marksman', 'shade');
        expect($m->rangeOf(1))->toBe(3);
        $m = sigTable('marksman', 'shade');
        $m->phase = Phase::Move;
        $m->hasMoved = false;
        $m->moved = 0;
        $m->move(1, [new Hex(0, 0)]);
        expect($m->rangeOf(1))->toBe(2);
    });

    it('Fortified stops enemy cards taking tiles next to the Warden, but not far from it', function () {
        $m = sigTable('shade', 'warden');
        $m->board->claim(new Hex(2, 0), 2);
        $m->board->claim(new Hex(3, 0), 2);     // next to the Warden at 2,0
        $m->board->claim(new Hex(-3, 0), 2);    // far away
        $m->players[1]->hex = new Hex(0, 0);
        expect($m->isProtected(new Hex(3, 0), 1))->toBeTrue()->and($m->isProtected(new Hex(-3, 0), 1))->toBeFalse()
            ->and($m->isProtected(new Hex(3, 0), 2))->toBeFalse();   // your own tiles are yours to change
    });

    it('Fortified blocks a Scorched Earth blast on protected tiles only', function () {
        $m = sigTable('shade', 'warden');
        foreach ([[2, 1], [3, 0], [3, -1], [1, 1], [1, 0]] as [$q, $r]) {
            $m->board->claim(new Hex($q, $r), 2);
        }
        $m->players[1]->deck->hand = [1];
        $m->players[1]->deck->cards = [1 => 'scorch'] + $m->players[1]->deck->cards;
        $m->playCard(1, 1, new CardTarget(hex: new Hex(2, 0)));
        $m->pending !== null && $m->passReaction(2);
        expect($m->board->ownerOf(new Hex(3, 0)))->toBe(2)->and($m->board->ownerOf(new Hex(2, 1)))->toBe(2);
    });

    it('Light Step lets the Shade walk through forest at normal cost', function () {
        $r = CardRegistry::default();
        $deck = fn () => Deck::fromDefinitions(array_fill(0, 20, 'plan-ahead'));
        foreach (['shade' => 3, 'warden' => 0] as $champ => $expectTiles) {
            [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats($champ), 2 => $r->championStats('warden')], [1 => $deck(), 2 => $deck()], $r, new Randomizer(new Mt19937(1)));
            $m->board->setTerrain(new Hex(2, 0), Terrain::Forest);
            $m->board->setTerrain(new Hex(1, 0), Terrain::Forest);
            $m->players[1]->hex = new Hex(3, 0);
            $m->moved = 0;
            $reach = array_map(fn ($h) => $h->key(), $m->reachableHexes(1));
            if ($champ === 'shade') {
                expect($reach)->toContain('0,0');     // 3 forest-or-plain steps with Speed 4 to spare
            } else {
                expect($reach)->not->toContain('0,0');  // Speed 2 against two forests
            }
        }
    });
});
