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
 * @property string $game_type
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
 * @property bool $team_mode
 * @property ?Carbon $turn_deadline
 * @property ?int $deadline_actor
 */
class Game extends Model
{
    use HasFactory;

    public const TYPE_HOLDFAST = 'holdfast';

    public const TYPE_GAUNTLET = 'gauntlet';

    public const LOBBY = 'lobby';

    public const ACTIVE = 'active';

    public const DRAFTING = 'drafting';

    public const DEPLOYING = 'deploying';

    public const FINISHED = 'finished';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['practice' => 'boolean', 'deploy_choice' => 'boolean', 'deploy' => 'array', 'rules' => 'array', 'state' => 'array', 'draft' => 'array', 'pending_until' => 'datetime', 'bot_ready_at' => 'datetime', 'team_mode' => 'boolean', 'turn_hours' => 'integer', 'turn_deadline' => 'datetime', 'deadline_actor' => 'integer'];
    }

    /** The team a seat plays for in a team game: odd seats against even seats. */
    public static function teamOf(int $seat): int
    {
        return $seat % 2;
    }

    /** Whether this seat won, counting the whole winning team in a team game. */
    public function seatWon(int $seat): bool
    {
        if ($this->winner_seat === null) {
            return false;
        }

        return $this->team_mode ? self::teamOf($seat) === self::teamOf($this->winner_seat) : $seat === $this->winner_seat;
    }

    /** The card duel only: Gauntlet runs also have a seat, and must not count as matches. */
    public function isHoldfast(): bool
    {
        return $this->game_type === self::TYPE_HOLDFAST;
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

    /** The uuid of a Gauntlet run that can still be played (a run that has ended is not offered again), or null. */
    public static function playableRun(?string $uuid): ?string
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }

        return self::query()->where('uuid', $uuid)->where('game_type', self::TYPE_GAUNTLET)->where('status', '!=', self::FINISHED)->value('uuid');
    }

    public function isLobby(): bool
    {
        return $this->status === self::LOBBY;
    }
}
