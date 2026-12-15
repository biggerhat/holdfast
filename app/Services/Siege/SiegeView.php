<?php

namespace App\Services\Siege;

use App\Game\Cards\CardRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Weekly;
use App\Models\Game;
use Illuminate\Support\Collection;

/** What the Siege page shows: the board, your defences, the coming wave and the last one's replay. */
final class SiegeView
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** @return array<string, mixed> */
    public function for(Game $game, SiegeEngine $e, ?int $seat = null): array
    {
        // in a co-op siege each defender sees their own Champion, gold and ability; the other's is told apart as `partner`
        $e->actAs($seat ?? 1);
        try {
            return $this->build($game, $e, $seat);
        } finally {
            $e->actAs(1);
        }
    }

    /** @return array<string, mixed> */
    private function build(Game $game, SiegeEngine $e, ?int $seat): array
    {
        $other = $e->actor === 1 ? 2 : 1;
        $partner = $e->seats()[$other] ?? null;
        $last = $e->last;
        if ($last !== null && $e->actor === 2) {
            // the replay's numbers at the top are this defender's own
            $last['before']['gold'] = $last['before']['gold2'] ?? $last['before']['gold'];
            $last['earned'] = $last['earned2'] ?? $last['earned'];
            $last['income'] = $last['income2'] ?? $last['income'];
        }
        $rules = $e->rules();
        $map = $e->map();
        $next = $e->isFinished() ? null : $e->nextWave();
        $paths = $e->paths();
        $forecast = $next === null ? ['routes' => [], 'flow' => []] : $e->forecast();

        return [
            'uuid' => $game->uuid,
            'version' => $game->version,
            'finished' => $e->isFinished(),
            'won' => $e->winnerSeat() === 1,
            'wave' => $e->wave,
            'waves' => $rules->waves(),
            'endless' => $e->endless,
            'coop' => $e->coop ? ['present' => $e->present, 'ready' => $e->ready, 'you' => $seat ?? 1, 'invite' => $e->present < 2 ? route('siege.join', $game) : null] : null,
            'allowed' => $rules->d['allowed_kinds'] ?? null,
            'twist' => $e->weekly === null ? null : ['week' => $e->weekly, 'name' => Weekly::challenge($e->weekly)['name'], 'text' => Weekly::challenge($e->weekly)['text']],
            'daily' => $e->daily,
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
            'champion_target' => $e->targets[$e->actor === 2 ? 'champion2' : 'champion'] ?? 'first',
            'partner' => $partner === null ? null : ['id' => $partner['champion'], 'name' => $this->championName($partner['champion']), 'hex' => $partner['hex'], 'gold' => $partner['gold'], 'target' => $e->targets[$e->actor === 2 ? 'champion' : 'champion2'] ?? 'first'],
            'targeting' => $rules->d['targeting'],
            'armed' => $e->armed,
            'ability_cd' => $e->abilityCd,
            'barricades' => array_map(fn (string $edge, array $b) => [
                'edge' => $edge, 'refund' => $e->refund($b['spent']), 'level' => (int) ($b['level'] ?? 1), 'max_level' => $rules->maxLevel('barricade'),
                'hp' => $e->hpOf($edge, true), 'max_hp' => $e->maxHp($edge, true), 'repair' => $e->repairCost($edge),
                'upgrade' => ($b['level'] ?? 1) < $rules->maxLevel('barricade') ? (int) $rules->level('barricade', ($b['level'] ?? 1) + 1)['cost'] : null,
            ], array_keys($e->barricades), array_values($e->barricades)),
            'rubble' => array_map(fn (string $key, int $n) => ['key' => $key, 'waves' => $n], array_keys($e->rubble), array_values($e->rubble)),
            'deaths' => $e->deaths,
            'repair_all' => array_sum(array_map(fn (string $k) => $e->repairCost($k), array_keys($e->wear))),
            'max_barricades' => $e->maxBarricades(),
            'structures' => array_map(fn (string $hex, array $s) => ['hex' => $hex, 'kind' => $s['kind'], 'level' => $s['level'], 'refund' => $e->refund($s['spent']), 'target' => $e->targets[$hex] ?? 'first', 'owner' => $s['owner'] ?? 1, 'hp' => $e->hpOf($hex), 'max_hp' => $e->maxHp($hex), 'repair' => $e->repairCost($hex)], array_keys($e->structures), array_values($e->structures)),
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
                // how each kind of walker will come at it as things stand: its route, the first wall or tower it would have to break, and what the way costs
                'routes' => $forecast['routes'],
                'flow' => $forecast['flow'],
                'special' => $e->specialWarnings($next),
            ],
            'last' => $last,
            'tick_ms' => 100,
        ];
    }

    /**
     * A finished siege, for the page you can share: nothing private (no ids but the game's own, a name only if they signed in).
     *
     * @return array<string, mixed>
     */
    public function result(Game $game, SiegeEngine $e): array
    {
        $rules = $e->rules();
        $name = fn (string $kind): string => $kind === 'champion' ? $this->championName($e->champion) : ($kind === 'post' ? $this->championName($e->champion).' Post' : ($rules->d['structures'][$kind]['name'] ?? $kind));
        $credit = collect($e->credit)->sortDesc();
        $total = max(1, (int) $credit->sum());
        $leaked = collect($e->last['enemies'] ?? [])->filter(fn (array $en) => ($en['end'][1] ?? null) === 'leaked');
        $mutators = $rules->d['mutators'] ?? [];

        return [
            'uuid' => $game->uuid,
            'who' => $game->seats->first()?->user->name ?? 'A defender',
            'champion' => $this->championName($e->champion),
            'won' => $e->winnerSeat() === 1,
            'held' => $e->held(),
            'waves' => $rules->waves(),
            'endless' => $e->endless,
            'daily' => $e->daily,
            'kills' => $e->kills,
            'credit' => $credit->map(fn (int $dealt, string $kind) => ['name' => $name($kind), 'damage' => $dealt, 'pct' => (int) round($dealt * 100 / $total)])->values()->all(),
            'history' => array_map(fn (array $h) => [...$h, 'mutator' => $h['mutator'] === null ? null : ($mutators[$h['mutator']]['name'] ?? null)], $e->history),
            'leaked' => $leaked->groupBy('name')->map(fn ($g, string $n) => ['name' => $n, 'unit' => $g[0]['unit'], 'count' => count($g), 'kind' => $g[0]['kind']])->values()->all(),
            'boons' => array_map(fn (string $id) => $rules->d['boons'][$id]['name'], $e->boons),
            'advice' => $e->winnerSeat() === 1 ? [] : $this->advice($e, $leaked, $credit->all()),
        ];
    }

    /**
     * What to try next, from how the siege ended.
     *
     * @param  Collection<int, array<string, mixed>>  $leaked
     * @param  array<string, int>  $credit
     * @return list<string>
     */
    private function advice(SiegeEngine $e, Collection $leaked, array $credit): array
    {
        $out = [];
        $kinds = $leaked->pluck('kind')->unique()->all();
        if (in_array('fly', $kinds, true)) {
            $out[] = 'Fliers got through: they ignore barricades and towers in the way. Keep shooters with range near the core, and set one to aim at Fliers first.';
        }
        if (in_array('break', $kinds, true)) {
            $out[] = 'Siege units broke your barricades down. Kill them before they reach the walls, with a shooter covering each barricade.';
        }
        if (in_array('leap', $kinds, true)) {
            $out[] = 'Skirmishers vault barricades, so a maze does not slow them: they only care about what stands on the tiles.';
        }
        $total = max(1, array_sum($credit));
        if (($credit['champion'] ?? 0) * 100 / $total > 60) {
            $out[] = 'Your Champion did most of the killing. More shooters, or upgrades, would take the load off them.';
        }
        if ($e->gold >= 20) {
            $out[] = "You fell with {$e->gold} gold unspent: build or upgrade before you start a wave.";
        }
        if (collect($e->structures)->where('kind', 'depot')->isEmpty() && $e->wave >= 6) {
            $out[] = 'You never built a Depot: its income is what pays for the upgrades of the late waves.';
        }
        $last = collect($e->history)->last();
        if ($last !== null && $last['mutator'] !== null) {
            $out[] = 'The wave that beat you was a '.($e->rules()->d['mutators'][$last['mutator']]['name'] ?? 'twisted').' wave: '.($e->rules()->d['mutators'][$last['mutator']]['text'] ?? '');
        }

        return array_slice($out, 0, 4);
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
