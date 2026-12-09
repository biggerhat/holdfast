<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property string $status
 * @property int $max_players
 * @property string $mode
 * @property ?array<string, mixed> $draft
 * @property bool $deploy_choice
 * @property ?array<string, mixed> $deploy
 * @property ?array<string, mixed> $rules
 * @property ?array<string, mixed> $state
 * @property int $version
 * @property ?int $winner_seat
 * @property ?Carbon $pending_until
 * @property ?Carbon $bot_ready_at
 * @property int $turn_hours
 * @property ?Carbon $turn_deadline
 * @property ?int $deadline_actor
 */
class Game extends Model
{
    use HasFactory;

    public const LOBBY = 'lobby';

    public const ACTIVE = 'active';

    public const DRAFTING = 'drafting';

    public const DEPLOYING = 'deploying';

    public const FINISHED = 'finished';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['practice' => 'boolean', 'deploy_choice' => 'boolean', 'deploy' => 'array', 'rules' => 'array', 'state' => 'array', 'draft' => 'array', 'pending_until' => 'datetime', 'bot_ready_at' => 'datetime', 'turn_hours' => 'integer', 'turn_deadline' => 'datetime', 'deadline_actor' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return HasMany<Seat, $this> */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class)->orderBy('number');
    }

    /** @return HasMany<GameEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(GameEvent::class);
    }

    public function isLobby(): bool
    {
        return $this->status === self::LOBBY;
    }
}
