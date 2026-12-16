<?php

namespace App\Game;

/** The game's data files (`resources/game/<name>.json`), read and decoded once per process. */
final class GameData
{
    /** @var array<string, array<mixed>> */
    private static array $loaded = [];

    /** @return array<mixed> */
    public static function read(string $name): array
    {
        return self::$loaded[$name] ??= json_decode((string) file_get_contents(resource_path("game/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
