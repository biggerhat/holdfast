<?php

namespace App\Http\Controllers;

use App\Game\Delve\DelveRules;
use App\Game\Live\LiveToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The live-play spike: one page, and a door that signs the token the game server (`live:serve`) lets people in with. */
class LiveController extends Controller
{
    public function show(): Response
    {
        abort_unless(config('live.enabled'), 404);

        return Inertia::render('Live/Play', [
            // where the browser connects: the configured URL, or this host on the game server's port
            'socket' => ['url' => config('live.url'), 'port' => (int) config('live.port')],
        ]);
    }

    /** The dungeon crawler prototype: the same game server, another room type. */
    public function delve(): Response
    {
        abort_unless(config('live.enabled'), 404);

        return Inertia::render('Delve/Play', [
            'socket' => ['url' => config('live.url'), 'port' => (int) config('live.port')],
            'champions' => array_map(fn (string $id) => ['id' => $id, 'name' => DelveRules::default()->championName($id), ...DelveRules::default()->champion($id)], DelveRules::default()->championIds()),
        ]);
    }

    public function join(Request $request): JsonResponse
    {
        abort_unless(config('live.enabled'), 404);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:20'],
            'room' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,24}$/'],
            'game' => ['nullable', 'in:arena,delve'],
            'champion' => ['nullable', 'string', 'in:'.implode(',', DelveRules::default()->championIds())],
        ]);
        $game = $data['game'] ?? 'arena';
        // a session id the game server keeps a seat for, so a dropped connection can come back to its place
        $sid = $request->session()->get('live.sid') ?? tap(Str::random(24), fn (string $s) => $request->session()->put('live.sid', $s));
        $name = $request->user() instanceof User ? $request->user()->name : (trim((string) ($data['name'] ?? '')) ?: 'Guest '.random_int(100, 999));

        return response()->json([
            'token' => LiveToken::issue((string) config('app.key'), $data['room'] ?? 'main', $sid, $name, game: $game, opts: $game === 'delve' ? ['champion' => $data['champion'] ?? 'warden'] : []),
            'name' => $name,
        ]);
    }
}
