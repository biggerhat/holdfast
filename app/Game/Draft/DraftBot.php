<?php

namespace App\Game\Draft;

/**
 * Picks for a bot in a draft, from rating tables measured by bot-vs-bot simulation (php artisan holdfast:simulate --ratings=...).
 * A Champion is chosen by how it has done against the Champions already taken, a Coach or Sponsor by how well it has done
 * alongside the bot's own Champion. With no tables (or an unknown pack) it falls back to a random pick.
 */
final class DraftBot
{
    /** @param  array<string, mixed>  $ratings */
    public function __construct(private readonly array $ratings = []) {}

    public static function fromFile(?string $path = null): self
    {
        $path ??= resource_path('game/draft_ratings.json');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return new self(is_array($data) ? $data : []);
    }

    /**
     * @param  array<string, mixed>  $draft  the draft state
     * @param  list<string>  $options  what may still be picked
     */
    public function choose(array $draft, int $seat, array $options): string
    {
        $stage = Draft::stage($draft);
        $best = null;
        $bestScore = -INF;
        foreach ($options as $id) {
            $score = $this->score($stage, $draft, $seat, $id) + mt_rand(-20, 20) / 1000; // a little noise: bots should not all pick alike
            if ($score > $bestScore) {
                [$best, $bestScore] = [$id, $score];
            }
        }

        return $best ?? $options[array_rand($options)];
    }

    /** @param  array<string, mixed>  $draft */
    private function score(?string $stage, array $draft, int $seat, string $id): float
    {
        $r = $this->ratings;
        if ($stage === 'champion') {
            $base = $r['champion'][$id] ?? 0.5;
            $enemies = array_filter($draft['picks']['champion'], fn ($c, $s) => $s !== $seat, ARRAY_FILTER_USE_BOTH);
            if ($enemies === []) {
                return $base;
            }
            $vs = array_map(fn ($e) => $r['matchup']["{$id}|{$e}"] ?? 0.5, $enemies);

            return 0.35 * $base + 0.65 * (array_sum($vs) / count($vs));
        }
        $mine = $draft['picks']['champion'][$seat] ?? null;
        $table = $stage === 'coach' ? 'champion_coach' : 'champion_sponsor';

        return $r[$table]["{$mine}|{$id}"] ?? $r[$stage][$id] ?? 0.5;
    }
}
