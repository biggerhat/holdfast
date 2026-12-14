<?php

namespace App\Services\Gauntlet;

use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\Run\UnitLedger;
use App\Models\Game;
use App\Services\Game\GameService;

/**
 * A finished Gauntlet run as plain data, for looking into balance after the fact (`GET /gauntlet/runs/{uuid}/report`):
 * the picks, every round's fight (both boards, who dealt the damage), the run's end state and the seed to replay it.
 * Only finished runs are reported, so it never shows a shop or a draw that is still to come.
 */
class RunReport
{
    public function __construct(private readonly GameService $games, private readonly Picks $picks) {}

    /** @return array<string, mixed> */
    public function for(Game $game): array
    {
        $run = $this->games->engine($game);
        assert($run instanceof RunEngine);
        $state = $run->toArray(withPool: false);
        $fights = $game->events()->where('type', 'fight')->orderBy('id')->get()->keyBy(fn ($e) => $e->data['round']);
        $name = fn (string $kind, ?string $id) => $id === null ? null : rescue(fn () => $this->picks->find($kind, $id)['name'], $id, false);

        return [
            'uuid' => $game->uuid,
            'finished_at' => $game->updated_at?->toIso8601String(),
            'seed' => $state['seed'],
            'status' => $state['status'],
            'difficulty' => $state['difficulty'] ?? null,
            'placement' => $state['placement'],
            'round' => $state['round'],
            'hp' => $state['hp'],
            'level' => $state['level'],
            'record' => ['wins' => $state['wins'], 'losses' => $state['losses']],
            'picks' => $state['picks'],
            'pick_names' => [
                'commander' => $name('commanders', $state['picks']['commander'] ?? null),
                'coach' => $name('coaches', $state['picks']['coach'] ?? null),
                'sponsor' => $name('sponsors', $state['picks']['sponsor'] ?? null),
            ],
            'modifier' => $state['modifier'],
            'relics' => $state['relics'],
            'board' => $state['board'],
            'bench' => $state['bench'],
            'stash' => $state['stash'],
            'table' => array_map(fn (array $r) => array_intersect_key($r, array_flip(['kind', 'commander', 'hp', 'out', 'wins', 'losses'])), $state['rivals']),
            'rounds' => array_map(function (array $h) use ($fights) {
                $fight = $fights->get($h['round'])?->data;
                if ($fight === null) {
                    return $h;
                }
                $side = fn (string $s) => array_values(array_map(fn (array $u) => ['unit' => $u['unit'], 'star' => $u['star'], 'hex' => $u['hex']], array_filter($fight['setup'], fn (array $u) => $u['side'] === $s)));

                return [...$h, 'ghost' => $fight['ghost'] ?? null, 'mine' => $side('a'), 'theirs' => $side('b'),
                    'ledger' => UnitLedger::fromFight($fight['setup'], $fight['events'])];
            }, $state['history']),
            'units' => $state['stats'],
        ];
    }

    /**
     * The latest finished runs, newest first: enough to find one to report on, nothing about who played it.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 20): array
    {
        return Game::query()->where('game_type', Game::TYPE_GAUNTLET)->where('status', Game::FINISHED)
            ->orderByDesc('updated_at')->limit($limit)->get()
            ->map(function (Game $game) {
                $s = $game->state;

                return ['uuid' => $game->uuid, 'finished_at' => $game->updated_at?->toIso8601String(), 'status' => $s['status'] ?? null, 'round' => $s['round'] ?? null, 'difficulty' => $s['difficulty'] ?? null,
                    'placement' => $s['placement'] ?? null, 'picks' => $s['picks'] ?? null, 'report' => route('gauntlet.runs.report', $game)];
            })->values()->all();
    }
}
