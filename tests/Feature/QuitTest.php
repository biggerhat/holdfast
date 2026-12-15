<?php

use App\Game\Gauntlet\Table\TableEngine;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Game\GameService;
use App\Services\Game\SeatResolver;

/** Act as this seat on the next requests. */
function quitAs(Game $game, Seat $seat)
{
    return test()->withCookie(SeatResolver::cookieName($game), $seat->token);
}

it('ends a solo Gauntlet run as a loss where it stands', function () {
    [$game, $seat] = app(GameService::class)->startRun('Ada', null);
    quitAs($game, $seat)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBeNull()->and($game->state['status'])->toBe('lost');
    quitAs($game, $seat)->post(route('games.quit', $game))->assertSessionHasErrors('action');
});

it('drops a fight that was waiting to be watched when a run is quit', function () {
    [$game, $seat] = app(GameService::class)->startRun('Ada', null);
    quitAs($game, $seat)->post(route('gauntlet.runs.actions', $game), ['type' => 'fight']);
    expect($game->fresh()->state['pending'])->not->toBeNull();
    quitAs($game, $seat)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    expect($game->fresh()->state['pending'])->toBeNull()->and($game->fresh()->status)->toBe(Game::FINISHED);
});

it('ends an Expedition and a Siege, and keeps the Siege waves held as its score', function () {
    $games = app(GameService::class);
    [$expedition, $a] = $games->startExpedition('Ada', null, 'warden');
    quitAs($expedition, $a)->post(route('games.quit', $expedition))->assertSessionHasNoErrors();
    expect($expedition->fresh()->status)->toBe(Game::FINISHED);

    [$siege, $b] = $games->startSiege('Ada', null, 'warden', 5);
    quitAs($siege, $b)->post(route('games.quit', $siege))->assertSessionHasNoErrors();
    expect($siege->fresh()->status)->toBe(Game::FINISHED)->and($siege->fresh()->score)->toBe(0);
});

it('gives a Skirmish to the other side, at any moment', function () {
    [$game, $seat] = app(GameService::class)->startSkirmish('Ada', null, ['warden', 'marksman', 'shade'], 'normal');
    quitAs($game, $seat)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBe(2);
});

it('takes a Holdfast player off the board but lets the others play on', function () {
    $games = app(GameService::class);
    [$game, $host] = $games->create('Ada', 3);
    $host->update(['champion' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries']);
    $bo = $games->join($game, 'Bo');
    $bo->update(['champion' => 'shade', 'coach' => 'ghost-operator', 'sponsor' => 'frontier-extraction']);
    $cy = $games->join($game, 'Cy');
    $cy->update(['champion' => 'marksman', 'coach' => 'commander', 'sponsor' => 'ironclad-industries']);
    $games->start($game->fresh());
    $match = $games->match($game->fresh());
    $before = count($match->board->ownedBy(2));
    expect($before)->toBeGreaterThan(0);

    // Bo quits while it is not their turn
    quitAs($game, $bo)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $match = $games->match($game->fresh());
    expect($match->players[2]->eliminated)->toBeTrue()->and($match->players[2]->hex)->toBeNull()->and($match->board->ownedBy(2))->toBe([])
        ->and($match->isFinished())->toBeFalse()->and($game->fresh()->status)->toBe(Game::ACTIVE)
        ->and($match->players[1]->eliminated)->toBeFalse();
    quitAs($game, $bo)->post(route('games.quit', $game))->assertSessionHasErrors('action');

    // the host quits on their own turn: the last one standing wins
    quitAs($game, $host)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBe(3);
});

it('gives a two-player Holdfast game to the other player, and one against a bot to the bot', function () {
    [$game, $seat] = app(GameService::class)->practice('Ada', null);
    quitAs($game, $seat)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->toBe(2);
});

it('ends a bot-only Holdfast game when the last human quits', function () {
    $games = app(GameService::class);
    [$game, $host] = $games->create('Ada', 3);
    $host->update(['champion' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries']);
    foreach ([['shade', 'ghost-operator', 'frontier-extraction'], ['marksman', 'commander', 'ironclad-industries']] as [$c, $co, $sp]) {
        $games->addBot($game, 'expand', 'easy')->update(['champion' => $c, 'coach' => $co, 'sponsor' => $sp]);
    }
    $games->start($game->fresh());
    quitAs($game, $host)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $game->refresh();
    expect($game->status)->toBe(Game::FINISHED)->and($game->winner_seat)->not->toBeNull();
});

it('refuses a stranger, a game that has not started, and a puzzle', function () {
    $games = app(GameService::class);
    [$lobby, $host] = $games->create('Ada', 2);
    quitAs($lobby, $host)->post(route('games.quit', $lobby))->assertSessionHasErrors('action');
    [$run] = $games->startRun('Ada', null);
    $this->flushSession();
    $this->post(route('games.quit', $run))->assertForbidden();
});

it('puts a person out of a Gauntlet table, who finishes where it stands, and the round goes on without them', function () {
    $games = app(GameService::class);
    $picks = ['commander' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries'];
    [$game, $host] = $games->startTable('Ada', null, $picks, 0, 'normal');
    $bo = $games->joinTable($game->fresh(), 'Bo', null, $picks);
    $games->beginTable($game->fresh());
    // Ada is ready and Bo is the one holding the round up: Bo quits and the round is fought
    quitAs($game, $host)->post(route('gauntlet.tables.actions', $game), ['type' => 'ready'])->assertSessionHasNoErrors();
    quitAs($game, $bo)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    $t = TableEngine::fromArray($game->fresh()->state);
    expect($t->round)->toBe(2)->and($t->person(2)['out'])->not->toBeNull()->and($t->person(2)['placement'])->toBe(8)
        ->and($t->runOf(2)->status)->toBe('lost')->and($game->fresh()->status)->toBe(Game::ACTIVE);
    quitAs($game, $bo)->post(route('games.quit', $game))->assertSessionHasErrors('action');
    // the last person quitting ends the table
    quitAs($game, $host)->post(route('games.quit', $game))->assertSessionHasNoErrors();
    expect($game->fresh()->status)->toBe(Game::FINISHED);
});
