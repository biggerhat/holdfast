<?php

namespace App\Game\Live;

/**
 * What the web app hands a player so the game server will let them in without sharing sessions: a short-lived, signed claim
 * (room, session id, name). Signed with the app key, so the game server needs no database to check it.
 */
final class LiveToken
{
    /** @param array<string, string> $opts what the game wants to know about the player (a Champion) */
    public static function issue(string $key, string $room, string $sid, string $name, int $ttl = 300, ?int $now = null, string $game = 'arena', array $opts = []): string
    {
        $body = rtrim(strtr(base64_encode(json_encode(['r' => $room, 's' => $sid, 'n' => $name, 'g' => $game, 'o' => $opts, 'x' => ($now ?? time()) + $ttl], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $body.'.'.self::sign($key, $body);
    }

    /** @return ?array{room: string, sid: string, name: string, game: string, opts: array<string, string>} null for anything forged, mangled or past its time */
    public static function verify(string $key, string $token, ?int $now = null): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || ! hash_equals(self::sign($key, $parts[0]), $parts[1])) {
            return null;
        }
        $claim = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);
        if (! is_array($claim) || ! is_string($claim['r'] ?? null) || ! is_string($claim['s'] ?? null) || ! is_string($claim['n'] ?? null) || ($claim['x'] ?? 0) < ($now ?? time())) {
            return null;
        }

        $opts = is_array($claim['o'] ?? null) ? array_filter($claim['o'], is_string(...)) : [];

        return ['room' => $claim['r'], 'sid' => $claim['s'], 'name' => $claim['n'], 'game' => is_string($claim['g'] ?? null) ? $claim['g'] : 'arena', 'opts' => $opts];
    }

    private static function sign(string $key, string $body): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $key, true)), '+/', '-_'), '=');
    }
}
