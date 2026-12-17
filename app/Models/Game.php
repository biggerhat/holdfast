<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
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
 * @property ?string $puzzle
 * @property ?int $score
 */
class Game extends Model
{
    use HasFactory;

    public const TYPE_HOLDFAST = 'holdfast';

    public const TYPE_GAUNTLET = 'gauntlet';

    public const TYPE_SKIRMISH = 'skirmish';

    public const TYPE_EXPEDITION = 'expedition';

    public const TYPE_SIEGE = 'siege';

    /** Gauntlet for several people at one table (`Gauntlet\Table\TableEngine`), the rest of its eight seats made-up players. */
    public const TYPE_TABLE = 'gauntlet_table';

    public const LOBBY = 'lobby';

    public const ACTIVE = 'active';

    public const DRAFTING = 'drafting';

    public const DEPLOYING = 'deploying';

    public const FINISHED = 'finished';

    protected $guarded = ['id'];

    /**
     * The ids of the puzzles a user has solved.
     *
     * @return list<string>
     */
    public static function solvedPuzzles(int $userId): array
    {
        return self::query()->whereNotNull('puzzle')->where('winner_seat', 1)
            ->whereHas('seats', fn ($q) => $q->where('number', 1)->where('user_id', $userId))
            ->distinct()->pluck('puzzle')->all();
    }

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
        if ($this->game_type === self::TYPE_SIEGE && isset($this->state['winners'])) {
            return in_array($seat, $this->state['winners'], true);   // a siege can be won by several seats (the whole table, or one side of a Lapse)
        }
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

    /**
     * A player's run of a day's daily run, finished or not: one try a day for a signed-in player. Daily runs start on their
     * own day, so only that day's runs are read (their state, which says which day's run they are).
     */
    public static function dailyRunOf(int $userId, string $date): ?self
    {
        $from = Carbon::parse($date, 'UTC')->startOfDay();

        return self::query()->where('game_type', self::TYPE_GAUNTLET)->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addDay())
            ->whereHas('seats', fn ($q) => $q->where('user_id', $userId))->orderBy('id')->get()
            ->first(fn (self $g) => ($g->state['daily'] ?? null) === $date);
    }

    /** A player's siege of the given day, if they have begun it (one try a day). */
    public static function dailySiegeOf(int $userId, string $date): ?self
    {
        $from = Carbon::parse($date, 'UTC')->startOfDay();

        return self::query()->where('game_type', self::TYPE_SIEGE)->where('mode', 'daily')->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addDay())
            ->whereHas('seats', fn ($q) => $q->where('user_id', $userId))->orderBy('id')->get()
            ->first(fn (self $g) => ($g->state['daily'] ?? null) === $date);
    }

    /** A player's sieges of the given week (`o-\WW`), oldest first: a few tries a week. @return Collection<int, self> */
    public static function weeklySiegesOf(int $userId, string $week): Collection
    {
        $from = Carbon::now('UTC')->startOfWeek();

        return self::query()->where('game_type', self::TYPE_SIEGE)->where('mode', 'weekly')->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addWeek())
            ->whereHas('seats', fn ($q) => $q->where('user_id', $userId))->orderBy('id')->get()
            ->filter(fn (self $g) => ($g->state['weekly'] ?? null) === $week)->values();
    }

    /** How many days in a row (to today, or to yesterday if today's is not begun yet) the player has begun the daily siege. */
    public static function dailyStreak(int $userId): int
    {
        $days = self::query()->where('game_type', self::TYPE_SIEGE)->where('mode', 'daily')->where('created_at', '>=', now('UTC')->subDays(400))
            ->whereHas('seats', fn ($q) => $q->where('user_id', $userId))->get()->map(fn (self $g) => $g->state['daily'] ?? null)->filter()->unique()->flip();
        $day = now('UTC')->toDateString();
        if (! isset($days[$day])) {
            $day = now('UTC')->subDay()->toDateString();
        }
        $n = 0;
        while (isset($days[$day])) {
            $n++;
            $day = Carbon::parse($day, 'UTC')->subDay()->toDateString();
        }

        return $n;
    }

    public function isLobby(): bool
    {
        return $this->status === self::LOBBY;
    }
}
