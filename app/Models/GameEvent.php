<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A public thing that happened in a game, kept for the log. Private events (a hand being drawn) are never stored here.
 *
 * @property int $id
 * @property int $game_id
 * @property int $version
 * @property string $type
 * @property array<string, mixed> $data
 */
class GameEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
