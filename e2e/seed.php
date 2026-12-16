<?php

use App\Game\Gauntlet\Run\RunBotDriver;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use Illuminate\Contracts\Console\Kernel;

// Puts a started game into a known position for a browser scenario.
//   php e2e/seed.php <game-uuid> <scenario>
// Run with the same DB_DATABASE as the server under test (e2e/run.mjs does this).
// Everything is set to Ada (seat 1, at 3,0) in the Play phase with Bo (seat 2) next to her at 2,0, both on 8 Energy.

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$hands = [
    'reactions' => [['energy-strike', 'energy-strike', 'energy-strike'], ['brace', 'fall-back']],
    'reactions-empty' => [['energy-strike', 'energy-strike', 'energy-strike'], []],
    'struggle' => [['crushing-blow', 'energy-strike', 'energy-strike'], []],
    'struggle-pitch' => [['crushing-blow'], ['plan-ahead', 'plan-ahead']],
    'traps' => [['snare', 'static-mine'], []],
    'comms' => [['snare', 'static-mine'], []],
    'equipment' => [['servo-boots', 'sabotage', 'battery-pack'], []],
    'seized' => [[], []],
];
// equipment already in play, by seat index
$inPlay = ['equipment' => [1 => ['uplink', 'ablative-plating']]];
[$uuid, $scenario] = [$argv[1] ?? null, $argv[2] ?? null];

// a Gauntlet run: an item in the stash (items only drop from bosses and knockouts, too late for a first-round scenario)
if ($scenario === 'gauntlet-stash') {
    $game = Game::where('uuid', $uuid)->firstOrFail();
    $state = $game->state;
    $state['stash'][] = 'plasma-blade';
    // as if a boss had just dropped it: the shop shows it as spoils
    $state['loot'][] = ['from' => 'Shalehide', 'items' => ['plasma-blade'], 'sold' => []];
    $game->update(['state' => $state, 'version' => $game->version + 1]);
    echo "seeded {$scenario}\n";
    exit(0);
}
// a Gauntlet run played on by the bot to round 12 (a full board and bench, relics, a stash): for looking at a run in full
if ($scenario === 'gauntlet-midrun') {
    $game = Game::where('uuid', $uuid)->firstOrFail();
    $run = RunEngine::fromArray($game->state);
    $bot = new RunBotDriver(UnitRegistry::default(), 'stars');
    for ($guard = 0; $run->round < 12 && ! $run->isFinished() && $guard < 40; $guard++) {
        $bot->act($run);
    }
    $state = $run->toArray();
    $state['stash'] = [...$state['stash'], 'plasma-blade', 'plate-vest'];
    $game->update(['state' => $state, 'version' => $game->version + 1]);
    echo "seeded {$scenario} at round {$run->round}\n";
    exit(0);
}
if (! $uuid || ! isset($hands[$scenario])) {
    fwrite(STDERR, 'usage: seed.php <uuid> <'.implode('|', array_keys($hands))."> \n");
    exit(1);
}

$game = Game::where('uuid', $uuid)->firstOrFail();
$state = $game->state;
foreach ($hands[$scenario] as $i => $hand) {
    $table = $inPlay[$scenario][$i] ?? [];
    $k = count($table);
    $cards = array_values([...$table, ...$hand, ...array_fill(0, 20, 'plan-ahead')]);
    $state['players'][$i]['deck'] = [
        'cards' => array_combine(range(1, count($cards)), $cards),
        // an empty hand must be [], because range(1, 0) is [1, 0]
        'hand' => $hand === [] ? [] : range($k + 1, $k + count($hand)),
        'discard' => [], 'removed' => [],
        'draw' => range($k + count($hand) + 1, count($cards)),
    ];
    $state['players'][$i]['equipment'] = array_map(fn ($card, $n) => ['instance' => $n + 1, 'card' => $card, 'charge' => 0], $table, array_keys($table));
    $state['players'][$i]['energy'] = 8;
}
$state['players'][1]['hex'] = '2,0';
$state['phase'] = 'play';
$state['has_moved'] = true;   // nobody is dug in

if ($scenario === 'comms') {
    // Ada owns the Communications Array on her lane; Bo has a mine within its sight
    $state['board']['traps'] = ['1,-1' => ['owner' => 2, 'kind' => 'mine']];
    $state['board']['owners']['2,0'] = 1;
}

if ($scenario === 'seized') {
    // Ada holds the tile where Bo's Tower still stands: she can capture or dismantle it for what it cost
    $state['board']['owners']['2,0'] = 1;
    $state['board']['structures']['2,0'] = ['owner' => 2, 'kind' => 'tower'];
}

if ($scenario === 'struggle-pitch') {
    $state['players'][1]['energy'] = 1;   // Bo can only afford a bid of 1 without cards
}

$game->update(['state' => $state, 'version' => $game->version + 1]);
echo "seeded {$scenario}\n";
