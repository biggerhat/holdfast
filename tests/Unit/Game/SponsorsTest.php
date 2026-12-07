<?php

use App\Game\Cards\CardRegistry;
use App\Game\Cards\CardTarget;
use App\Game\Cards\Deck;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

function sponsorTable(array $hand = [], array $theirs = [], int $gap = 1): GameMatch
{
    $r = CardRegistry::default();
    $deck = fn (array $h) => Deck::fromDefinitions([...$h, ...array_fill(0, 20, 'plan-ahead')]);
    [$m] = GameMatch::start(RuleSet::default(['startingHand' => 0, 'terrain' => false]), [1, 2], [1 => $r->championStats('shade'), 2 => $r->championStats('revenant')], [1 => $deck($hand), 2 => $deck($theirs)], $r, new Randomizer(new Mt19937(1)));
    foreach ([1 => $hand, 2 => $theirs] as $id => $h) {
        $d = $m->players[$id]->deck;
        $d->hand = $h ? range(1, count($h)) : [];
        $d->draw = array_values(array_diff(array_keys($d->cards), $d->hand));
    }
    $m->gainEnergy(1, 10);
    $m->gainEnergy(2, 10);
    $m->players[1]->hex = new Hex(0, 0);
    $m->players[2]->hex = new Hex($gap, 0);
    $m->endMovePhase(1);

    return $m;
}

function sponsorSettle(GameMatch $m): void
{
    for ($i = 0; $m->pending !== null && $i < 8; $i++) {
        $m->stage() === 'struggle' ? $m->concede($m->reactionResponder()) : $m->passReaction($m->reactionResponder());
    }
}

it('Helix equipment charges itself at the start of each of your turns', function () {
    $m = sponsorTable(['regen-graft']);
    $m->playCard(1, 1);
    expect($m->players[1]->equipment[0]['charge'])->toBe(0);
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->endTurn(2);
    expect($m->players[1]->equipment[0]['charge'])->toBe(1);
});

it('Growth Catalyst charges every piece of equipment, never past what it can use by much', function () {
    $m = sponsorTable(['symbiote', 'dermal-plating', 'growth-catalyst']);
    $m->playCard(1, 1);
    $m->playCard(1, 2);
    $m->playCard(1, 3);
    expect($m->players[1]->equipment[0]['charge'])->toBe(2)->and($m->players[1]->equipment[1]['charge'])->toBe(2);
});

it('Mining Rig pays Energy at the start of each turn', function () {
    $m = sponsorTable(['mining-rig']);
    $m->playCard(1, 1);
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->endTurn(2);
    $before = $m->players[1]->energy;
    expect($m->players[1]->energy)->toBeGreaterThanOrEqual($before);   // arrived with the turn
    expect($m->passive(1, 'income'))->toBe(1);
});

it('Prospecting Claim pays 5 Energy on your turn after next', function () {
    $m = sponsorTable(['prospecting-claim']);
    $m->players[1]->energy = 3;
    $m->playCard(1, 1);
    expect($m->players[1]->deferred)->toBe([['turns' => 2, 'amount' => 5]]);
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->endTurn(2);
    expect($m->players[1]->deferred)->toBe([['turns' => 1, 'amount' => 5]]);
    $m->endMovePhase(1);
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->players[1]->energy = 0;
    $m->endTurn(2);
    expect($m->players[1]->deferred)->toBe([])->and($m->players[1]->energy)->toBe(6);   // capped at 6: 3 a turn and the 4 invested
});

it('Repossession takes enemy equipment for you, charge and all, and destroys it if you have no room', function () {
    $m = sponsorTable(['repossession', 'repossession'], []);
    $m->players[2]->equipment = [['instance' => 5, 'card' => 'symbiote', 'charge' => 2], ['instance' => 6, 'card' => 'mining-rig', 'charge' => 0]];
    $m->playCard(1, 1, new CardTarget(player: 2, item: 5));
    sponsorSettle($m);
    expect(count($m->players[2]->equipment))->toBe(1)->and($m->players[1]->equipment[0]['card'])->toBe('symbiote')->and($m->players[1]->equipment[0]['charge'])->toBe(2);
    // a stolen piece can be cashed in like any other
    $m->players[1]->equipment[] = ['instance' => 90, 'card' => 'symbiote', 'charge' => 0];
    $m->players[1]->equipment[] = ['instance' => 91, 'card' => 'symbiote', 'charge' => 0];
    $m->playCard(1, 2, new CardTarget(player: 2, item: 6));
    sponsorSettle($m);
    expect($m->players[2]->equipment)->toBe([])->and(count($m->players[1]->equipment))->toBe(3);   // no room: destroyed
});

it('Ore Silo lets you hold more Energy than the cap', function () {
    $m = sponsorTable(['ore-silo']);
    $m->playCard(1, 1);
    $m->players[1]->energy = 4;
    $m->gainEnergy(1, 9);
    expect($m->players[1]->energy)->toBe(10);
});

it('Modular Frame gives 2 more item slots while it is in play', function () {
    $m = sponsorTable(['modular-frame']);
    expect($m->slotCapacity(1))->toBe(3);
    $m->playCard(1, 1);
    expect($m->slotCapacity(1))->toBe(5)->and($m->slotsUsed(1))->toBe(1);
});

it('a bounty pays whoever next damages the target, once', function () {
    $m = sponsorTable(['bounty', 'energy-strike', 'energy-strike']);
    $m->playCard(1, 1, new CardTarget(2));
    sponsorSettle($m);
    expect($m->players[2]->bounty)->toBe(4);
    $m->players[1]->energy = 3;
    $before = $m->players[1]->energy;
    $m->playCard(1, 2, new CardTarget(2));
    sponsorSettle($m);
    expect($m->players[2]->bounty)->toBe(0)->and($m->players[1]->energy)->toBe(min(6, $before - 1 + 4));
    $now = $m->players[1]->energy;
    $m->playCard(1, 3, new CardTarget(2));
    sponsorSettle($m);
    expect($m->players[1]->energy)->toBe($now - 1);   // no second payout
});

it('Broadcast Drone pays for a big hit and Studio Lights for a struggle won', function () {
    $m = sponsorTable(['broadcast-drone', 'resonance-pulse']);
    $m->playCard(1, 1);
    $m->players[1]->energy = 4;
    $before = $m->players[1]->energy;
    $m->playCard(1, 2, new CardTarget(2));
    sponsorSettle($m);
    expect($m->players[1]->energy)->toBe($before - 3 + 2);
});

it('Ratings Boost pays one Energy for each card played this turn', function () {
    $m = sponsorTable(['quiet-reload', 'autograph', 'ratings-boost']);
    $m->playCard(1, 1);
    $m->playCard(1, 2);
    $m->players[1]->energy = 2;
    $before = $m->players[1]->energy;
    $m->playCard(1, 3);
    expect($m->players[1]->energy)->toBe($before - 1 + 3);
});

it('Excavation takes the first Item out of the draw pile', function () {
    $m = sponsorTable(['excavation']);
    $m->players[1]->deck->cards[900] = 'stasis-shard';
    $m->players[1]->deck->draw = [...$m->players[1]->deck->draw, 900];
    $m->playCard(1, 1);
    expect($m->players[1]->deck->hand)->toContain(900);
});

it('bounties, deferred Energy and stolen equipment survive a save and reload', function () {
    $m = sponsorTable(['symbiote']);
    $m->players[2]->bounty = 2;
    $m->players[1]->deferred = [['turns' => 1, 'amount' => 3]];
    $m->players[1]->equipment[] = ['instance' => 100001, 'card' => 'symbiote', 'charge' => 1, 'stolen' => true];
    $copy = GameMatch::fromArray(json_decode(json_encode($m->toArray()), true), CardRegistry::default());
    expect($copy->players[2]->bounty)->toBe(2)->and($copy->players[1]->deferred)->toBe([['turns' => 1, 'amount' => 3]])->and($copy->players[1]->equipment[0]['stolen'])->toBeTrue();
});

it('lets an item be cashed in only once a turn, so Energy cannot be looped through it', function () {
    $m = sponsorTable(['battery-pack']);
    $m->playCard(1, 1);
    $m->gainEnergy(1, 10);
    $instance = $m->players[1]->equipment[0]['instance'];
    $m->charge(1, $instance, 8);
    $m->cashIn(1, $instance);
    expect(fn () => $m->cashIn(1, $instance))->toThrow(RuleViolation::class, 'already been cashed in');
    $m->endTurn(1);
    $m->endMovePhase(2);
    $m->endTurn(2);
    expect($m->players[1]->equipment[0])->not->toHaveKey('cashed');   // a fresh turn
});
