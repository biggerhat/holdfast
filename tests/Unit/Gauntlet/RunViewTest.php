<?php

use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Services\Gauntlet\RunView;

it('counts what the bench would add to each trait, without counting a unit the board already has', function () {
    $run = RunEngine::start(5);
    $run->board = ['0,2' => ['unit' => 'husk', 'star' => 1]];                       // undying, frontline, organic
    $run->bench = array_fill(0, count($run->bench), null);
    $run->bench[0] = ['unit' => 'husk', 'star' => 1];                              // a copy: traits count units, not copies
    $run->bench[1] = ['unit' => 'thornkeeper', 'star' => 1];                       // roots, frontline, organic

    $traits = collect((new RunView(UnitRegistry::default()))->for($run)['traits'])->keyBy('id');

    expect($traits['undying']['bench'])->toBe(0)
        ->and($traits['frontline']['bench'])->toBe(1)
        ->and($traits['organic']['bench'])->toBe(1)
        // a trait only the bench carries is listed too, so the board's tracker can show it waiting
        ->and($traits['roots']['bench'])->toBe(1)
        ->and($traits['roots']['reached'])->toBe(0);
});
