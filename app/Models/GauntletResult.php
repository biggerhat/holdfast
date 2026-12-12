<?php

namespace App\Models;

use App\Game\Gauntlet\Run\Picks;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property ?int $user_id
 * @property string $name
 * @property int $rounds
 * @property bool $won
 * @property int $hp
 * @property ?array{commander: string, coach: string, sponsor: string} $picks
 */
class GauntletResult extends Model
{
    protected $guarded = [];

    /**
     * A player's Gauntlet record: finished runs, the best of them, the latest few, and (for their own dashboard) a run in progress.
     *
     * @return array{runs: int, won: int, best: ?array{rounds: int, won: bool, hp: int}, recent: list<array{rounds: int, won: bool, hp: int, team: list<string>}>, active: ?string}
     */
    public static function summary(int $userId, int $recent = 5, bool $withActive = false): array
    {
        $rows = self::query()->where('user_id', $userId)->orderByDesc('id')->get();
        $best = $rows->sortBy([['won', 'desc'], ['rounds', 'desc'], ['hp', 'desc']])->first();
        $picks = Picks::default();
        $active = null;
        if ($withActive) {
            $active = Game::query()->where('game_type', Game::TYPE_GAUNTLET)->where('status', Game::ACTIVE)
                ->whereHas('seats', fn ($q) => $q->where('user_id', $userId))->latest('id')->value('uuid');
        }

        return [
            'runs' => $rows->count(),
            'won' => $rows->where('won', true)->count(),
            'best' => $best ? ['rounds' => $best->rounds, 'won' => $best->won, 'hp' => $best->hp] : null,
            'recent' => $rows->take($recent)->map(fn (self $r) => [
                'rounds' => $r->rounds, 'won' => $r->won, 'hp' => $r->hp,
                'team' => array_values(array_filter([
                    rescue(fn () => $picks->find('commanders', (string) ($r->picks['commander'] ?? ''))['name'], null, false),
                    rescue(fn () => $picks->find('coaches', (string) ($r->picks['coach'] ?? ''))['name'], null, false),
                    rescue(fn () => $picks->find('sponsors', (string) ($r->picks['sponsor'] ?? ''))['name'], null, false),
                ])),
            ])->values()->all(),
            'active' => $active,
        ];
    }

    /** How many of a player's latest finished runs say how well they are doing. */
    public const RATING_RUNS = 10;

    /**
     * A player's Gauntlet rating: the average number of rounds their latest runs reached, in tenths (so 12.5 rounds is 125),
     * or null for a player with no finished run. Ghosts are matched to players of a like rating.
     */
    public static function rating(?int $userId): ?int
    {
        if ($userId === null) {
            return null;
        }
        $rounds = self::query()->where('user_id', $userId)->orderByDesc('id')->limit(self::RATING_RUNS)->pluck('rounds');

        return $rounds->isEmpty() ? null : (int) round($rounds->avg() * 10);
    }

    protected function casts(): array
    {
        return ['won' => 'boolean', 'picks' => 'array'];
    }
}
