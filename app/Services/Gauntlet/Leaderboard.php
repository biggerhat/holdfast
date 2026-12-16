<?php

namespace App\Services\Gauntlet;

use App\Game\Gauntlet\Run\Daily;
use App\Game\Gauntlet\Run\Picks;
use App\Models\GauntletResult;

/** The Gauntlet's best finished runs. */
final class Leaderboard
{
    private const LIMIT = 25;

    public function __construct(private readonly Picks $picks) {}

    /**
     * Wins first, a win on a harder table above one on an easier (runs from before there was a choice count as easy: it
     * was the table they had); then the rounds a run lasted, the table again, and health.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(bool $today): array
    {
        $table = "case difficulty when 'hard' then 3 when 'normal' then 2 else 1 end";

        return GauntletResult::query()
            ->when($today, fn ($q) => $q->where('daily', Daily::today())->whereNotNull('user_id'))
            ->orderByDesc('won')
            ->orderByRaw("case when won then {$table} else 0 end desc")
            ->orderByDesc('rounds')
            ->orderByRaw("{$table} desc")
            ->orderByDesc('hp')
            ->orderBy('id')
            ->limit(self::LIMIT)->get()
            ->map(fn (GauntletResult $r) => [
                'name' => $r->name,
                'difficulty' => $r->difficulty ?? 'easy',
                'rounds' => $r->rounds,
                'won' => $r->won,
                'hp' => $r->hp,
                'userId' => $r->user_id,
                'commander' => $this->pickName('commanders', $r->picks['commander'] ?? null),
                'coach' => $this->pickName('coaches', $r->picks['coach'] ?? null),
                'sponsor' => $this->pickName('sponsors', $r->picks['sponsor'] ?? null),
            ])->all();
    }

    private function pickName(string $kind, ?string $id): ?string
    {
        return $id ? ($this->picks->find($kind, $id)['name'] ?? null) : null;
    }
}
