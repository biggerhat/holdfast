<?php

namespace App\Services\Siege;

use App\Game\Cards\CardRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Models\Game;

/** What the Siege page shows: the board, your defences, the coming wave and the last one's replay. */
final class SiegeView
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** @return array<string, mixed> */
    public function for(Game $game, SiegeEngine $e): array
    {
        $rules = $e->rules();
        $map = $e->map();
        $next = $e->isFinished() ? null : $e->nextWave();
        $paths = $e->paths();

        return [
            'uuid' => $game->uuid,
            'finished' => $e->isFinished(),
            'won' => $e->winnerSeat() === 1,
            'wave' => $e->wave,
            'waves' => $rules->waves(),
            'endless' => $e->endless,
            'boons' => array_map(fn (string $id) => ['id' => $id, 'name' => $rules->d['boons'][$id]['name'], 'text' => $rules->d['boons'][$id]['text']], $e->boons),
            'offer' => $e->offer === null ? null : array_map(fn (string $id) => ['id' => $id, 'name' => $rules->d['boons'][$id]['name'], 'text' => $rules->d['boons'][$id]['text']], $e->offer),
            'skip_gold' => (int) ($rules->d['boon_skip_gold'] ?? 0),
            'held' => $e->held(),
            'lives' => $e->lives,
            'max_lives' => (int) $rules->d['lives'],
            'gold' => $e->gold,
            'kills' => $e->kills,
            'champion' => ['id' => $e->champion, 'name' => $this->championName($e->champion), ...$rules->champion($e->champion)],
            'champion_hex' => $e->championHex,
            'champion_target' => $e->targets['champion'] ?? 'first',
            'targeting' => $rules->d['targeting'],
            'armed' => $e->armed,
            'ability_cd' => $e->abilityCd,
            'barricades' => array_map(fn (string $edge, array $b) => ['edge' => $edge, 'refund' => $e->refund($b['spent'])], array_keys($e->barricades), array_values($e->barricades)),
            'max_barricades' => $e->maxBarricades(),
            'structures' => array_map(fn (string $hex, array $s) => ['hex' => $hex, 'kind' => $s['kind'], 'level' => $s['level'], 'refund' => $e->refund($s['spent']), 'target' => $e->targets[$hex] ?? 'first'], array_keys($e->structures), array_values($e->structures)),
            'board' => [
                'tiles' => array_map(fn ($h) => ['hex' => $h->key(), 'terrain' => $map->board->terrainAt($h)->value, 'buildable' => $map->buildable($h)], $map->board->grid->cells()),
                'walls' => $map->board->walls(),
                'spawns' => array_map(fn ($h) => $h->key(), $map->spawns()),
                'core' => SiegeMap::core()->key(),
            ],
            'catalogue' => collect($rules->d['structures'])->map(fn (array $s, string $kind) => ['name' => $kind === 'post' ? $this->championName($e->champion).' Post' : $s['name'], 'text' => $s['text'], 'levels' => $s['levels'], 'max' => $s['max'] ?? null])->all(),
            'next' => $next === null ? null : [
                'wave' => $e->wave + 1,
                'lanes' => $next['lanes'],
                'boss' => collect($next['enemies'])->firstWhere('boss', true)['name'] ?? null,
                'mutator' => $next['mutator'] === null ? null : ['id' => $next['mutator'], 'name' => $rules->d['mutators'][$next['mutator']]['name'], 'text' => $rules->d['mutators'][$next['mutator']]['text']],
                'groups' => collect($next['enemies'])->groupBy('unit')->map(fn ($g) => [
                    'unit' => $g[0]['unit'], 'name' => $g[0]['name'], 'tier' => $g[0]['tier'], 'boss' => $g[0]['boss'], 'count' => count($g), 'kind' => $g[0]['kind'] ?? 'walk', 'perk' => $g[0]['perk'] ?? null,
                    // what the scout reports on each kind: its health and armour, how fast it walks (tiles a second) and what it costs if it gets through
                    'hp' => $g[0]['hp'], 'armor' => $g[0]['armor'], 'speed' => round(10 / max(1, $g[0]['move']), 1), 'leak' => SiegeRules::leakCost($g[0]['tier'], $g[0]['boss']),
                ])->values()->all(),
                'total_hp' => array_sum(array_column($next['enemies'], 'hp')),
                'at_stake' => array_sum(array_map(fn (array $en) => SiegeRules::leakCost($en['tier'], $en['boss']), $next['enemies'])),
                'count' => count($next['enemies']),
                // a look one wave further on: where they come from and whether a boss leads them
                'after' => ($ahead = $e->waveAfter()) === null ? null : ['wave' => $e->wave + 2, 'lanes' => $ahead['lanes'], 'boss' => collect($ahead['enemies'])->firstWhere('boss', true)['name'] ?? null, 'mutator' => $ahead['mutator'] === null ? null : $rules->d['mutators'][$ahead['mutator']]['name'], 'count' => count($ahead['enemies'])],
                'paths' => array_map(fn (int $lane) => $paths[$lane], $next['lanes']),
            ],
            'last' => $e->last,
            'tick_ms' => 100,
        ];
    }

    public function championName(string $id): string
    {
        return collect($this->registry->componentSummaries('champions'))->firstWhere('id', $id)['name'] ?? $id;
    }

    /** @return list<array<string, mixed>> */
    public function champions(): array
    {
        $rules = SiegeRules::default();

        return array_map(fn (string $id) => ['id' => $id, 'name' => $this->championName($id), ...$rules->champion($id)], $rules->championIds());
    }
}
