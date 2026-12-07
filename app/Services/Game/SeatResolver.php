<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\Seat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** Works out which seat, if any, a request holds. A guest holds one by a secret in a cookie; a signed-in user also by account. */
class SeatResolver
{
    public const COOKIE_DAYS = 30;

    public static function cookieName(Game $game): string
    {
        return 'hf_seat_'.$game->uuid;
    }

    public function resolve(Request $request, Game $game): ?Seat
    {
        $token = $request->cookie(self::cookieName($game));
        if (is_string($token) && $token !== '') {
            $seat = $game->seats()->where('token', $token)->first();
            if ($seat) {
                return $seat;
            }
        }

        $user = $request->user();

        return $user ? $game->seats()->where('user_id', $user->id)->first() : null;
    }

    /** Remember this seat on this browser. */
    public function remember(Game $game, Seat $seat): void
    {
        Cookie::queue(self::cookieName($game), $seat->token, self::COOKIE_DAYS * 24 * 60);
    }
}
