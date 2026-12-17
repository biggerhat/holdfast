<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $game_id
 * @property int $number
 * @property string $name
 * @property string $token
 * @property ?int $user_id
 * @property string $champion
 * @property string $coach
 * @property string $sponsor
 * @property bool $is_bot
 * @property bool $ready
 * @property ?string $bot_style
 * @property ?string $bot_level
 */
class Seat extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token'];

    protected $casts = ['is_bot' => 'boolean', 'ready' => 'boolean'];

    /** @return BelongsTo<Game, $this> */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isHost(): bool
    {
        return $this->number === 1;
    }
}
