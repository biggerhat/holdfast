<?php

use App\Game\Contracts\GameEngine;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Types\GameTypes;
use App\Game\Types\HoldfastType;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\User;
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

describe('the two games on one site', function () {
    it('shows both games on the front door, and the card duel on its own page', function () {
        $this->get('/')->assertInertia(fn ($page) => $page->component('Welcome')->has('champions', 8));
        $this->get('/characters/warden')->assertInertia(fn ($page) => $page->component('Character')->where('commander.text', fn ($t) => is_string($t) && $t !== ''));
        $this->get('/holdfast')->assertInertia(fn ($page) => $page->component('Holdfast/Home')->has('champions', 8));
    });

    it('explains the Gauntlet from the engine numbers and lists every unit and trait', function () {
        $this->get('/gauntlet/rules')->assertInertia(fn ($page) => $page->component('Gauntlet/Rules')->where('rules.startHp', Rules::START_HP)->where('rules.rounds', Rules::MAX_ROUNDS)
            ->where('rules.augmentRounds', Rules::AUGMENT_ROUNDS)->where('rules.bossDrops', Rules::BOSS_DROPS)->where('rules.players', 8)
            ->has('lists.coaches', 6)->has('lists.sponsors', 6)->has('lists.modifiers', 10)->has('lists.augments', 14)->has('lists.items', 3)->has('lists.items.0.list', 6));
        $this->get('/gauntlet/units')->assertInertia(fn ($page) => $page->component('Gauntlet/Units')->has('units', 47)->has('traits', 17)->has('commanders', 8));
    });

    it('shows each Champion as a Commander on the characters page', function () {
        $this->get('/characters')->assertInertia(fn ($page) => $page->has('commanderRoles', 8)->has('commanderRoles.warden.units', 5));
    });

    it('keeps Gauntlet runs out of the card duel matches, record and stats, and shows them as their own record', function () {
        $user = User::factory()->create();
        [$run, $seat] = app(GameService::class)->startRun('Solo', $user, 5);
        GauntletResult::create(['game_id' => $run->id, 'user_id' => $user->id, 'name' => 'Solo', 'rounds' => 7, 'won' => false, 'hp' => 0, 'picks' => ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'gone']]);

        $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page->has('matches', 0)->has('record', 0)
            ->where('gauntlet.runs', 1)->where('gauntlet.active', $run->uuid)->where('gauntlet.best.rounds', 7)->where('gauntlet.recent.0.team.0', 'Juggernaut'));
        $this->get("/players/{$user->id}")->assertInertia(fn ($page) => $page->where('player.games', 0)->has('matches', 0)->where('gauntlet.runs', 1));
        $this->get('/stats')->assertInertia(fn ($page) => $page->where('matches', 0)->has('champions', 0));
    });
});
