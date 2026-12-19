<?php

use App\Game\Hex\Hex;
use App\Game\Hex\HexGrid;
use App\Game\Live\LiveRoom;
use App\Game\Live\LiveToken;

function liveRoom(int $players = 2): LiveRoom
{
    $room = new LiveRoom;
    for ($i = 1; $i <= $players; $i++) {
        $room->join("sid-{$i}", "P{$i}");
    }

    return $room;
}

function stepsOf(LiveRoom $room, int $n): void
{
    for ($i = 0; $i < $n; $i++) {
        $room->step();
    }
}

it('seats up to four, gives a returning session its seat back and refuses a fifth', function () {
    $room = liveRoom(4);
    expect($room->join('sid-2', 'again'))->toBe(2)->and($room->join('sid-9', 'late'))->toBeNull();
    $room->leave(3);
    expect($room->join('sid-9', 'late'))->toBe(3);
});

it('walks one tile every few ticks round the blocks, and only through open tiles', function () {
    $room = liveRoom();
    $room->intent(1, ['t' => 'move', 'to' => '3,0']);
    $room->step();
    expect($room->snapshot()['players'][1]['hex'])->toBe('4,0');   // the first step is at once
    stepsOf($room, LiveRoom::STEP_TICKS - 1);
    expect($room->snapshot()['players'][1]['hex'])->toBe('4,0');   // then it waits a step's worth
    $room->step();
    expect($room->snapshot()['players'][1]['hex'])->toBe('3,0');
    $room->intent(1, ['t' => 'move', 'to' => '2,-1']);   // a wall: not a place to go
    expect($room->snapshot()['players'][1]['moving'])->toBeFalse();
    $room->intent(1, ['t' => 'move', 'to' => '99,99']);   // off the board
    $room->intent(1, ['t' => 'move', 'to' => 'nonsense']);
    expect($room->snapshot()['players'][1]['hex'])->toBe('3,0');
});

it('can reach every open tile from every spawn', function () {
    $room = liveRoom(4);
    $grid = HexGrid::hexagon(LiveRoom::RADIUS);
    foreach ($grid->cells() as $cell) {
        if (! $room->standable($cell)) {
            continue;
        }
        $room->intent(1, ['t' => 'stop']);
        $room->intent(1, ['t' => 'move', 'to' => $cell->key()]);
        expect($cell->key() === '5,0' || $room->snapshot()['players'][1]['moving'])->toBeTrue("no way to {$cell->key()}");
    }
});

it('strikes only within range, only when ready, and rests between strikes', function () {
    $room = liveRoom();
    $room->intent(1, ['t' => 'attack', 'target' => 2]);
    stepsOf($room, LiveRoom::BUFFER_TICKS + 1);
    expect($room->snapshot()['players'][2]['hp'])->toBe(LiveRoom::HP);   // they stand ten tiles apart
    // walk Ada into reach
    $room->intent(1, ['t' => 'move', 'to' => '-3,0']);
    $guard = 0;
    while (Hex::fromKey($room->snapshot()['players'][1]['hex'])->distanceTo(Hex::fromKey('-5,0')) > LiveRoom::RANGE && $guard++ < 200) {
        $room->step();
    }
    $room->intent(1, ['t' => 'attack', 'target' => 2]);
    $room->step();
    expect($room->snapshot()['players'][2]['hp'])->toBe(LiveRoom::HP - LiveRoom::DAMAGE);
    $room->intent(1, ['t' => 'attack', 'target' => 2]);
    $room->step();
    expect($room->snapshot()['players'][2]['hp'])->toBe(LiveRoom::HP - LiveRoom::DAMAGE)->and($room->snapshot()['players'][1]['ready_at'])->toBeGreaterThan($room->tick);
    stepsOf($room, LiveRoom::ATTACK_TICKS);
    $room->intent(1, ['t' => 'attack', 'target' => 2]);
    $room->step();
    expect($room->snapshot()['players'][2]['hp'])->toBe(LiveRoom::HP - 2 * LiveRoom::DAMAGE);
});

it('downs a player, brings them back, and ends the room at the win', function () {
    $room = liveRoom();
    $room->intent(1, ['t' => 'move', 'to' => '-3,0']);
    $guard = 0;
    while (Hex::fromKey($room->snapshot()['players'][1]['hex'])->distanceTo(Hex::fromKey('-5,0')) > LiveRoom::RANGE && $guard++ < 200) {
        $room->step();
    }
    $downs = 0;
    for ($i = 0; $i < 4000 && $room->winner === null; $i++) {
        $room->intent(1, ['t' => 'attack', 'target' => 2]);
        $room->step();
        foreach ($room->snapshot()['events'] as $e) {
            $downs += $e['e'] === 'down' ? 1 : 0;
        }
        if ($room->snapshot()['players'][2]['down']) {
            expect($room->snapshot()['players'][2]['hp'])->toBe(0);
        }
    }
    expect($room->winner)->toBe(1)->and($downs)->toBe(LiveRoom::WIN_KILLS)->and($room->snapshot()['players'][1]['kills'])->toBe(LiveRoom::WIN_KILLS);
    // a finished room takes no more intents and no new players
    $room->intent(1, ['t' => 'move', 'to' => '0,0']);
    expect($room->join('sid-new', 'late'))->toBeNull();
});

it('keeps a dropped player\'s seat for a while, then frees it', function () {
    $room = liveRoom();
    $room->disconnect(2);
    stepsOf($room, LiveRoom::GRACE_TICKS - 1);
    expect($room->snapshot()['players'])->toHaveCount(2)->and($room->snapshot()['players'][2]['away'])->toBeTrue();
    expect($room->join('sid-2', 'P2'))->toBe(2)->and($room->snapshot()['players'][2]['away'])->toBeFalse();
    $room->disconnect(2);
    stepsOf($room, LiveRoom::GRACE_TICKS + 2);
    expect($room->snapshot()['players'])->toHaveCount(1);
});

it('ignores a client that sends rubbish', function () {
    $room = liveRoom();
    foreach ([[], ['t' => 'fly'], ['t' => 'move'], ['t' => 'move', 'to' => ['1,0']], ['t' => 'attack', 'target' => 'two'], ['t' => 'attack', 'target' => 1], ['t' => 'attack', 'target' => 9]] as $bad) {
        $room->intent(1, $bad);
    }
    $room->intent(7, ['t' => 'move', 'to' => '0,0']);   // no such seat
    stepsOf($room, 5);
    expect($room->snapshot()['players'][1]['hex'])->toBe('5,0');
});

it('signs a token that only the app key can make, and that runs out', function () {
    $token = LiveToken::issue('secret', 'main', 'sid-1', 'Ada', 300, 1000);
    expect(LiveToken::verify('secret', $token, 1100))->toBe(['room' => 'main', 'sid' => 'sid-1', 'name' => 'Ada', 'game' => 'arena', 'opts' => []])
        ->and(LiveToken::verify('other-key', $token, 1100))->toBeNull()
        ->and(LiveToken::verify('secret', $token, 1301))->toBeNull()
        ->and(LiveToken::verify('secret', 'x.y', 1100))->toBeNull()
        ->and(LiveToken::verify('secret', 'garbage', 1100))->toBeNull();
    [$body, $sig] = explode('.', $token);
    $forged = rtrim(strtr(base64_encode(json_encode(['r' => 'main', 's' => 'sid-1', 'n' => 'Mallory', 'x' => 9999999999])), '+/', '-_'), '=');
    expect(LiveToken::verify('secret', "{$forged}.{$sig}", 1100))->toBeNull();
});
