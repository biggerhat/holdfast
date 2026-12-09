<?php

use App\Game\Contracts\GameEngine;
use App\Game\Types\GameTypes;
use App\Game\Types\HoldfastType;
use App\Models\Game;
use App\Services\Game\GameService;

it('resolves Holdfast by key and as the default for a game row', function () {
    $types = app(GameTypes::class);

    expect($types->keys())->toContain(Game::TYPE_HOLDFAST)
        ->and($types->get('holdfast'))->toBeInstanceOf(HoldfastType::class)
        ->and($types->for(new Game))->toBeInstanceOf(HoldfastType::class);
});

it('refuses a game type nobody registered', function () {
    app(GameTypes::class)->get('chess');
})->throws(InvalidArgumentException::class);

it('stores the game type on a new game and loads its engine from it', function () {
    [$game] = app(GameService::class)->create('Tester', 2);
    expect($game->fresh()->game_type)->toBe('holdfast');
});

it('loads a saved Holdfast match as a GameEngine', function () {
    $svc = app(GameService::class);
    [$game] = $svc->practice('Tester');

    $engine = $svc->engine($game);

    expect($engine)->toBeInstanceOf(GameEngine::class)
        ->and($engine->awaitedSeat())->toBeInt()
        ->and($engine->isFinished())->toBeFalse();
});
