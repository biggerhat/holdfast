<?php

namespace App\Services\Siege;

use App\Game\Siege\Daily;
use App\Game\Siege\Weekly;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The lists on the Siege start page: your sieges, the best ones, today's siege and this week's. */
final class SiegeBoards
{
    private const LIMIT = 10;

    public function __construct(private readonly SiegeView $views) {}

    /** The player's latest sieges. @return list<array<string, mixed>> */
    public function mine(User $user): array
    {
        return Seat::query()->where('user_id', $user->id)
            ->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_SIEGE))->with('game')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Seat $s) => [
                'uuid' => $s->game->uuid,
                'champion' => $this->views->championName((string) $s->champion),
                'held' => (int) $s->game->score,
                'finished' => $s->game->status === Game::FINISHED,
                'won' => $s->game->seatWon($s->number),
                'endless' => $s->game->mode === 'endless',
            ])->all();
    }

    /** The longest sieges ever held in a mode, by signed-in players. @return list<array<string, mixed>> */
    public function best(string $mode): array
    {
        return $this->finished($mode)->with('seats.user')
            ->orderByDesc('score')->orderBy('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Game $g) => $this->row($g, ['won' => $g->winner_seat === 1]))->all();
    }

    /** Today's siege: the Champion, the player's try (if any) and today's board. @return array<string, mixed> */
    public function daily(?User $user): array
    {
        $date = Daily::today();
        $from = now('UTC')->startOfDay();
        $board = $this->finished('daily')->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addDay())->with('seats.user')->get()
            ->filter(fn (Game $g) => ($g->state['daily'] ?? null) === $date)
            ->map(fn (Game $g) => $this->row($g, ['kills' => $this->kills($g), 'won' => $g->winner_seat === 1], champion: false))
            ->sortBy([['held', 'desc'], ['kills', 'desc']])->values()->take(self::LIMIT)->all();
        $mine = $user === null ? null : Game::dailySiegeOf($user->id, $date);

        return [
            'date' => $date,
            'champion' => $this->views->championName(Daily::champion($date)),
            'board' => $board,
            'mine' => $mine === null ? null : ['uuid' => $mine->uuid, 'finished' => $mine->status === Game::FINISHED, 'held' => (int) $mine->score],
            'streak' => $user === null ? 0 : Game::dailyStreak($user->id),
        ];
    }

    /** This week's siege: its twist, the player's tries and the week's best, one try a player. @return array<string, mixed> */
    public function weekly(?User $user): array
    {
        $week = Weekly::week();
        $from = now('UTC')->startOfWeek();
        $best = $this->finished('weekly')->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addWeek())->with('seats.user')->get()
            ->filter(fn (Game $g) => ($g->state['weekly'] ?? null) === $week)
            ->groupBy(fn (Game $g) => $g->seats->first()?->user_id)
            ->map(fn ($tries) => $tries->sortBy([['score', 'desc'], ['state.kills', 'desc']])->first())
            ->map(fn (Game $g) => $this->row($g, ['kills' => $this->kills($g), 'won' => $g->winner_seat === 1]))
            ->sortBy([['held', 'desc'], ['kills', 'desc']])->values()->take(self::LIMIT)->all();
        $tries = $user === null ? collect() : Game::weeklySiegesOf($user->id, $week);
        $challenge = Weekly::challenge($week);

        return [
            'week' => $week,
            'name' => $challenge['name'],
            'text' => $challenge['text'],
            'board' => $best,
            'tries_left' => max(0, Weekly::TRIES - $tries->count()),
            'tries' => $tries->map(fn (Game $g) => ['uuid' => $g->uuid, 'finished' => $g->status === Game::FINISHED, 'held' => (int) $g->score])->all(),
        ];
    }

    /**
     * Finished sieges of one mode that a signed-in player held.
     *
     * @return Builder<Game>
     */
    private function finished(string $mode): Builder
    {
        return Game::query()->where('game_type', Game::TYPE_SIEGE)->where('mode', $mode)->where('status', Game::FINISHED)->whereNotNull('score')
            ->whereHas('seats', fn ($q) => $q->whereNotNull('user_id'));
    }

    private function kills(Game $g): int
    {
        return (int) ($g->state['kills'] ?? 0);
    }

    /**
     * One line of a board: who held how long, and with which Champion unless the board is for one Champion.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function row(Game $g, array $extra, bool $champion = true): array
    {
        $seat = $g->seats->first();

        return [
            'name' => $seat?->user->name ?? '',
            ...($champion ? ['champion' => $this->views->championName((string) $seat?->champion)] : []),
            'held' => (int) $g->score,
            ...$extra,
        ];
    }
}
