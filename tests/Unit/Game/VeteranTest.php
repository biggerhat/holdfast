<?php

use App\Game\Cards\CardRegistry;
use App\Game\Rules\RuleSet;

it('gives every Champion a veteran perk in the data', function () {
    $reg = CardRegistry::default();
    foreach (['warden', 'marksman', 'shade', 'graviton', 'revenant', 'rootwarden', 'swarmkeeper', 'aeronaut'] as $id) {
        $v = $reg->championStats($id)->veteran;
        expect($v)->not->toBeNull()->and($v['name'])->toBeString()->and($v['text'])->toBeString();
    }
});

it('turns veterans on from round 8 by default and can switch them off', function () {
    expect((new RuleSet)->veteranFromRound)->toBe(8);
    expect(RuleSet::fromArray(['veteranFromRound' => 0])->veteranFromRound)->toBe(0);
});
