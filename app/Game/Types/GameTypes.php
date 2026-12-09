<?php

namespace App\Game\Types;

use App\Game\Contracts\GameType;
use App\Models\Game;
use InvalidArgumentException;

/** Every game the site can host, by the key stored in `games.game_type`. Register a new game here (AppServiceProvider). */
final class GameTypes
{
    /** @var array<string, GameType> */
    private array $types = [];

    public function __construct(GameType ...$types)
    {
        foreach ($types as $type) {
            $this->types[$type->key()] = $type;
        }
    }

    public function get(string $key): GameType
    {
        return $this->types[$key] ?? throw new InvalidArgumentException("Unknown game type: {$key}");
    }

    public function for(Game $game): GameType
    {
        return $this->get($game->game_type ?? Game::TYPE_HOLDFAST);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->types);
    }
}
