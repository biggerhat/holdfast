<?php

use App\Game\Engine\Deployment;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use App\Models\Game;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;

function deployGame(string $map = 'classic'): array
{
    $service = app(GameService::class);
    [$game, $host] = $service->create('Ada', 2, null, $map, 'standard', true);
    $service->join($game, 'Bo');
    $service->start($game->fresh());

    return [$game->fresh(), $host, $game->seats()->where('number', 2)->first()];
}

it('lists only edge tiles, never an inner hole', function () {
    foreach (['classic', 'ring', 'ruins', 'corridor'] as $map) {
        [$board] = GameMatch::layoutBoard(RuleSet::default(['map' => $map, 'mapSeed' => 5]), 2);
        $edge = Deployment::edge($board);
        expect($edge)->not->toBeEmpty();
        foreach ($edge as $key) {
            expect($board->grid->contains(Hex::fromKey($key)))->toBeTrue();
        }
    }
    [$classic] = GameMatch::layoutBoard(RuleSet::default(['map' => 'classic']), 2);
    expect(Deployment::edge($classic))->toHaveCount(18);
});

it('keeps starts three tiles apart', function () {
    [$board] = GameMatch::layoutBoard(RuleSet::default(['map' => 'classic']), 2);
    $legal = Deployment::legal($board, [1 => '3,0'], 2);
    expect($legal)->not->toContain('3,0')->not->toContain('3,-1')->not->toContain('2,1')->toContain('-3,0');
    foreach ($legal as $k) {
        expect(Hex::fromKey($k)->distanceTo(new Hex(3, 0)))->toBeGreaterThanOrEqual(3);
    }
    expect(Deployment::legal($board, [1 => '3,0'], 1))->toContain('3,0');
});

it('waits for each player in turn, then starts the match on the chosen tiles in a drawn order', function () {
    [$game, $ada, $bo] = deployGame();
    expect($game->status)->toBe(Game::DEPLOYING)->and($game->deploy['order'])->toHaveCount(2);
    $first = $game->deploy['order'][0];
    [$one, $two] = $first === 1 ? [$ada, $bo] : [$bo, $ada];
    $service = app(GameService::class);

    // the one who is not up cannot choose
    expect(fn () => $service->deployPick($two, '3,0'))->toThrow(RuntimeException::class);
    // nor can anyone choose a tile that is not on the edge
    expect(fn () => $service->deployPick($one, '0,0'))->toThrow(RuntimeException::class);

    $service->deployPick($one, '3,0');
    expect($game->fresh()->status)->toBe(Game::DEPLOYING);
    expect(fn () => $service->deployPick($two, '2,1'))->toThrow(RuntimeException::class);   // too close
    $service->deployPick($two, '-3,0');

    $game = $game->fresh();
    expect($game->status)->toBe(Game::ACTIVE);
    $players = collect($game->state['players'])->keyBy('id');
    expect($players[$one->number]['hex'])->toBe('3,0')->and($players[$two->number]['hex'])->toBe('-3,0');
    expect($game->events()->where('type', 'turn_order')->exists())->toBeTrue();
});

it('lets a bot choose for itself and leaves the rest to the human', function () {
    $service = app(GameService::class);
    foreach (range(1, 6) as $i) {
        [$game, $host] = $service->create('Ada', 2, null, 'classic', 'standard', true);
        $service->addBot($game, 'expand', 'normal');
        $service->start($game->fresh());
        $game = $game->fresh();
        expect($game->status)->toBe(Game::DEPLOYING);
        // the bot has already chosen if it was first in the order; the human is always the one being waited for
        expect(GameService::deployPicker($game->deploy))->toBe($host->number)->and(count($game->deploy['picks']))->toBe($game->deploy['order'][0] === $host->number ? 0 : 1);
    }
});

it('shows the board to the picker with the tiles they may take', function () {
    [$game, $ada, $bo] = deployGame();
    $up = $game->deploy['order'][0] === 1 ? $ada : $bo;
    $other = $up->number === 1 ? $bo : $ada;
    $this->withCookie(SeatResolver::cookieName($game), $up->token)->get(route('games.show', $game))
        ->assertInertia(fn ($p) => $p->component('Games/Show')->where('game.status', 'deploying')->has('game.deploy.cells')->where('game.deploy.picker', $up->number)->has('game.deploy.legal', 18));
    $this->withCookie(SeatResolver::cookieName($game), $other->token)->get(route('games.show', $game))
        ->assertInertia(fn ($p) => $p->where('game.deploy.legal', []));
    $this->withCookie(SeatResolver::cookieName($game), $up->token)->post(route('games.deploy', $game), ['hex' => '0,0'])->assertSessionHasErrors('deploy');
    $this->withCookie(SeatResolver::cookieName($game), $up->token)->post(route('games.deploy', $game), ['hex' => '0,3'])->assertSessionDoesntHaveErrors();
});

it('is off unless the host asks for it', function () {
    $service = app(GameService::class);
    [$game] = $service->create('Ada', 2);
    $service->join($game, 'Bo');
    $service->start($game->fresh());
    expect($game->fresh()->status)->toBe(Game::ACTIVE);
});

it('draws the turn order before turn 1, so the creator does not always go first', function () {
    config(['holdfast.shuffle_turn_order' => true]);
    $service = app(GameService::class);
    $firsts = [];
    for ($i = 0; $i < 24; $i++) {
        [$game] = $service->create('Ada', 2, null, 'classic', 'standard', false);
        $service->join($game, 'Bo');
        $service->start($game->fresh());
        $match = $service->match($game->fresh());
        $firsts[] = $match->activePlayerId();
        expect($match->order)->toHaveCount(2);
    }
    expect(array_unique($firsts))->toHaveCount(2);
});
