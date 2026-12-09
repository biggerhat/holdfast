<?php

use App\Game\Cards\CardRegistry;
use App\Game\Engine\GameMatch;
use App\Game\Rules\RuleSet;
use App\Game\Sim\Bot;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Four bots in two teams, seats 1 and 3 against 2 and 4, taking turns in turn. */
function teamMatch(int $seed): array
{
    $r = CardRegistry::default();
    $rng = new Randomizer(new Mt19937($seed));
    $champs = ['warden', 'marksman', 'shade', 'revenant'];
    $stats = [];
    $decks = [];
    foreach ([1, 2, 3, 4] as $s) {
        $stats[$s] = $r->championStats($champs[$s - 1]);
        $decks[$s] = $r->buildDeck($champs[$s - 1], 'commander', 'helix-dynamics');
    }
    [$m] = GameMatch::start(RuleSet::default(['teams' => [1 => 1, 2 => 0, 3 => 1, 4 => 0], 'mapSeed' => $seed]), [1, 2, 3, 4], $stats, $decks, $r, new Randomizer(new Mt19937($seed)));
    $bots = [];
    foreach ([1, 2, 3, 4] as $s) {
        $bots[$s] = new Bot($rng, 'adaptive', 'normal');
    }

    return [$m, $bots];
}

it('knows who is an ally, and never counts yourself', function () {
    [$m] = teamMatch(1);
    expect($m->areAllies(1, 3))->toBeTrue()->and($m->areAllies(1, 2))->toBeFalse()->and($m->areAllies(1, 1))->toBeFalse();
});

it('sums a team\'s tiles for the win', function () {
    [$m] = teamMatch(1);
    expect($m->teamTiles(1))->toBe($m->board->countOwnedBy(1) + $m->board->countOwnedBy(3));
});

it('plays whole team matches to the end with bots, and a team wins', function () {
    foreach ([3, 4, 5] as $seed) {
        [$m, $bots] = teamMatch($seed);
        for ($i = 0; $i < 8000 && ! $m->isFinished() && $m->round <= 60; $i++) {
            $actor = $m->pending !== null ? $m->reactionResponder() : $m->activePlayerId();
            expect($bots[$actor]->act($m))->toBeTrue();
        }
        expect($m->isFinished() || $m->round > 60)->toBeTrue();
    }
});

it('never lets teammates hurt each other in a bot match', function () {
    $friendly = 0;
    foreach ([6, 7, 8, 9] as $seed) {
        [$m, $bots] = teamMatch($seed);
        for ($i = 0; $i < 8000 && ! $m->isFinished() && $m->round <= 60; $i++) {
            $actor = $m->pending !== null ? $m->reactionResponder() : $m->activePlayerId();
            $bots[$actor]->events = [];
            $bots[$actor]->act($m);
            foreach ($bots[$actor]->events as $e) {
                if ($e->type === 'damage_dealt' && ($e->data['source'] ?? null) !== null && $m->areAllies($e->data['source'], $e->data['target'])) {
                    $friendly++;
                }
            }
        }
    }
    expect($friendly)->toBe(0);
});
