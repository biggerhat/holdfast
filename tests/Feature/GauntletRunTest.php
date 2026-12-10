<?php

use App\Game\Contracts\GameEngine;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Types\GameTypes;
use App\Models\Game;
use App\Services\Game\GameService;

/** A stored solo run, as the generic game services see it: a game row of type gauntlet with the run as its state. */
function storedRun(int $seed = 5): array
{
    [$game, $seat] = app(GameService::class)->create('Runner', 1);
    $game->update(['game_type' => Game::TYPE_GAUNTLET, 'status' => Game::ACTIVE, 'state' => RunEngine::start($seed)->toArray()]);

    return [$game->fresh(), $seat];
}

it('registers the solo run as a game type that loads a saved run', function () {
    $type = app(GameTypes::class)->get('gauntlet');
    $state = RunEngine::start(9)->toArray();

    $engine = $type->load(json_decode(json_encode($state), true));

    expect($engine)->toBeInstanceOf(GameEngine::class)->and($engine->toArray())->toBe($state);
});

it('plays a stored run through the same service as any other game', function () {
    [$game, $seat] = storedRun();
    $service = app(GameService::class);
    $offered = $game->state['shop'][0];

    $service->act($game, $seat, ['type' => 'buy', 'slot' => 0]);

    $game->refresh();
    expect($offered)->not->toBeNull()
        ->and($game->version)->toBeGreaterThan(0)
        ->and($game->state['shop'][0])->toBeNull()
        ->and($game->state['bench'][0]['unit'])->toBe($offered)
        ->and($game->state['gold'])->toBeLessThan(5)
        ->and($service->engine($game))->toBeInstanceOf(RunEngine::class);
});

it('logs a fight to the game log so it can be watched again', function () {
    [$game, $seat] = storedRun();

    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    $fight = $game->events()->where('type', 'fight')->first();
    expect($fight)->not->toBeNull()->and($fight->data['round'])->toBe(1)->and($fight->data['events'])->not->toBeEmpty()->and($fight->data['setup'])->toBeArray();
});

it('refuses a rule violation without changing the stored run', function () {
    [$game, $seat] = storedRun();
    $before = $game->state;

    expect(fn () => app(GameService::class)->act($game, $seat, ['type' => 'buy', 'slot' => 9]))->toThrow(RuleViolation::class);

    expect($game->fresh()->state)->toBe($before);
});

it('finishes the game when the run ends, without a winner or a rating', function () {
    [$game, $seat] = storedRun();
    $state = $game->state;
    $state['hp'] = 1;
    $game->update(['state' => $state]);

    app(GameService::class)->act($game, $seat, ['type' => 'ready']);

    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBeNull()->and($game->state['status'])->toBe('lost');
});

it('has the stand-in bot play a whole round of a stored run', function () {
    [$game] = storedRun();
    $service = app(GameService::class);
    $engine = $service->engine($game);

    $bot = app(GameTypes::class)->for($game)->standIn();
    $bot->act($engine);

    expect($engine->round)->toBe(2)->and($bot->takeEvents())->not->toBeEmpty()->and($bot->takeEvents())->toBe([]);
});

it('keeps Holdfast-only code off a gauntlet game', function () {
    [$game] = storedRun();

    expect(fn () => app(GameService::class)->match($game))->toThrow(LogicException::class);
});
