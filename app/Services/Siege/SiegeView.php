<?php

namespace App\Services\Siege;

use App\Game\Cards\CardRegistry;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeMap;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Weekly;
use App\Models\Game;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** What the Siege page shows: the board, your defences, the coming wave and the last one's replay. */
final class SiegeView
{
    public function __construct(private readonly CardRegistry $registry) {}

    /**
     * Everything the page shows for one seat, the last wave's replay (`last`) included unless `$withReplay` is false: the page then gets it as a
     * prop of its own, which a reload leaves out until a wave has been fought (it is the biggest part, and it only changes then).
     *
     * @return array<string, mixed>
     */
    public function for(Game $game, SiegeEngine $e, ?int $seat = null, bool $withReplay = true): array
    {
        // in a co-op siege each defender sees their own Champion, gold and ability; the others' are told apart as `partners`
        $e->actAs($seat ?? 1);
        try {
            return $this->build($game, $e, $seat, $withReplay);
        } finally {
            $e->actAs(1);
        }
    }

    /** The last wave's replay as one seat sees it (their own purse's numbers at the top). @return ?array<string, mixed> */
    public function replay(SiegeEngine $e, ?int $seat = null): ?array
    {
        $e->actAs($seat ?? 1);
        try {
            return $this->lastWave($e);
        } finally {
            $e->actAs(1);
        }
    }

    /** @return array<string, mixed> */
    private function build(Game $game, SiegeEngine $e, ?int $seat, bool $withReplay): array
    {
        $next = $e->isFinished() ? null : $e->nextWave();

        return [
            ...$this->progress($game, $e, $seat),
            ...$this->defenders($game, $e),
            ...$this->defences($e),
            // the scout's forecast is the same for every seat and costs a flow field per kind of walker: work it out once for a version of the game
            'next' => $next === null ? null : $this->cached($game, 'scout', fn () => $this->scout($e, $next)),
            'last_wave' => $e->last['wave'] ?? null,
            ...($withReplay ? ['last' => $this->lastWave($e)] : []),
            'tick_ms' => 100,
        ];
    }

    /**
     * What is the same for everyone at one version of a game, kept for a few minutes (each save of the game is a new version).
     *
     * @template T
     *
     * @param  callable(): T  $make
     * @return T
     */
    private function cached(Game $game, string $what, callable $make): mixed
    {
        if (! $game->exists) {
            return $make();
        }

        return Cache::remember("siege:{$game->uuid}:v{$game->version}:{$what}", now()->addMinutes(10), $make);
    }

    /**
     * Where the siege stands: the wave, lives, gold and the rules it is played under.
     *
     * @return array<string, mixed>
     */
    private function progress(Game $game, SiegeEngine $e, ?int $seat): array
    {
        $rules = $e->rules();
        $boon = fn (string $id) => ['id' => $id, 'name' => $rules->d['boons'][$id]['name'], 'text' => $rules->d['boons'][$id]['text']];
        $week = $e->weekly === null ? null : Weekly::challenge($e->weekly);
        $votesFor = fn (string $id) => array_map('intval', array_keys(array_filter($e->boonVotes, fn (string $v) => $v === $id)));   // who has voted for each boon (public, like the ballots)

        return [
            'uuid' => $game->uuid,
            'version' => $game->version,
            'finished' => $e->isFinished(),
            'won' => in_array($seat ?? 1, $e->winningSeats(), true),
            'wave' => $e->wave,
            // the map the siege is on: a co-op board grows when the host begins, and the page's copy of the map must follow
            'map_radius' => $e->map()->radius,
            'waves' => $e->totalWaves(),
            'endless' => $e->endless,
            'coop' => $e->coop ? [
                'present' => $e->present,
                'max' => $e->maxSeats(),
                'open' => $e->open,
                'ready' => $e->ready,
                'you' => $seat ?? 1,
                'host' => ($seat ?? 1) === 1,
                'invite' => $e->hasRoom() ? route('siege.join', $game) : null,
                'radius' => $e->rules()->radiusFor($e->present),
                'min' => $e->lapse ? (int) $e->rules()->d['lapse']['min_seats'] : 1,
            ] : null,
            'lapse' => $e->lapse ? $this->lapse($e, $seat ?? 1) : null,
            'log' => $e->coop ? $this->log($game, $e) : [],
            'allowed' => $rules->d['allowed_kinds'] ?? null,
            'twist' => $week === null ? null : ['week' => $e->weekly, 'name' => $week['name'], 'text' => $week['text']],
            'daily' => $e->daily,
            'boons' => array_map($boon, $e->boons),
            'offer' => $e->offer === null ? null : array_map(fn (string $id) => [...$boon($id), 'votes' => $votesFor($id)], $e->offer),
            'skip_votes' => $votesFor(''),
            'my_boon_vote' => $e->boonVotes[$seat ?? 1] ?? null,
            'boon_voters' => count($e->boonVoters()),
            'skip_gold' => (int) ($rules->d['boon_skip_gold'] ?? 0),
            'held' => $e->held(),
            'lives' => $e->lives,
            'max_lives' => (int) $rules->d['lives'],
            'gold' => $e->gold,
            'kills' => $e->kills,
        ];
    }

    /**
     * Your Champion, and the other defenders' in a co-op siege.
     *
     * @return array<string, mixed>
     */
    private function defenders(Game $game, SiegeEngine $e): array
    {
        $rules = $e->rules();
        $names = $game->seats->pluck('name', 'number');
        $others = [];
        foreach ($e->seats() as $number => $d) {
            if ($number === $e->actor) {
                continue;
            }
            $others[] = [
                'seat' => $number,
                'player' => (string) ($names[$number] ?? ''),
                'id' => $d['champion'],
                'name' => $this->championName($d['champion']),
                'hex' => $d['hex'],
                'gold' => $e->lapse ? null : $d['gold'],   // a Lapse hides the others' purses: a skim would show
                'target' => $e->targets[$e->championKey($number)] ?? 'first',
                'ready' => in_array($number, $e->ready, true),
                'out' => isset($e->out[$number]),
                'role' => $e->lapse ? ($e->out[$number] ?? ($e->isFinished() ? ($e->roles[$number] ?? null) : null)) : null,
            ];
        }

        return [
            'champion' => ['id' => $e->champion, 'name' => $this->championName($e->champion), ...$rules->champion($e->champion)],
            'champion_hex' => $e->championHex,
            'champion_target' => $e->targets[$e->championKey($e->actor)] ?? 'first',
            'partners' => $others,
            'targeting' => $rules->d['targeting'],
            'armed' => $e->armed,
            'ability_cd' => $e->abilityCd,
        ];
    }

    /**
     * What stands on the map and how worn it is: structures, barricades, rubble and where enemies have died.
     *
     * @return array<string, mixed>
     */
    private function defences(SiegeEngine $e): array
    {
        $rules = $e->rules();
        $maxBarricadeLevel = $rules->maxLevel('barricade');

        $barricade = function (string $edge, array $b) use ($e, $rules, $maxBarricadeLevel) {
            $level = (int) ($b['level'] ?? 1);

            return [
                'edge' => $edge, 'owner' => $b['owner'] ?? null, 'refund' => $e->refund($b['spent']), 'level' => $level, 'max_level' => $maxBarricadeLevel,
                'hp' => $e->hpOf($edge, true), 'max_hp' => $e->maxHp($edge, true), 'repair' => $e->repairCost($edge),
                'upgrade' => $level < $maxBarricadeLevel ? (int) $rules->level('barricade', $level + 1)['cost'] : null,
            ];
        };
        $structure = fn (string $hex, array $s) => [
            'hex' => $hex, 'kind' => $s['kind'], 'level' => $s['level'], 'refund' => $e->refund($s['spent']), 'target' => $e->targets[$hex] ?? 'first',
            'owner' => $s['owner'] ?? 1, 'hp' => $e->hpOf($hex), 'max_hp' => $e->maxHp($hex), 'repair' => $e->repairCost($hex),
        ];

        return [
            'barricades' => array_map($barricade, array_keys($e->barricades), array_values($e->barricades)),
            'rubble' => array_map(fn (string $key, int $n) => ['key' => $key, 'waves' => $n], array_keys($e->rubble), array_values($e->rubble)),
            'deaths' => $e->deaths,
            'repair_all' => array_sum(array_map(fn (string $k) => $e->repairCost($k), array_keys($e->wear))),
            'max_barricades' => $e->maxBarricades(),
            'structures' => array_map($structure, array_keys($e->structures), array_values($e->structures)),
        ];
    }

    /**
     * The map as the page draws it. It never changes during a siege, so the page gets it once.
     *
     * @return array{tiles: list<array<string, mixed>>, walls: list<string>, spawns: list<string>, core: string, radius: int}
     */
    public function board(SiegeEngine $e): array
    {
        $map = $e->map();

        return [
            'tiles' => array_map(fn ($h) => ['hex' => $h->key(), 'terrain' => $map->board->terrainAt($h)->value, 'buildable' => $map->buildable($h)], $map->board->grid->cells()),
            'walls' => $map->board->walls(),
            'spawns' => array_map(fn ($h) => $h->key(), $map->spawns()),
            'core' => SiegeMap::core()->key(),
            'radius' => $map->radius,
        ];
    }

    /**
     * What each structure kind is and costs (a Post is named after the Champion). Also sent once.
     *
     * @return array<string, array<string, mixed>>
     */
    public function catalogue(SiegeEngine $e): array
    {
        return collect($e->rules()->d['structures'])->map(fn (array $s, string $kind) => [
            'name' => $kind === 'post' ? $this->championName($e->champion).' Post' : $s['name'],
            'text' => $s['text'], 'levels' => $s['levels'], 'max' => $s['max'] ?? null,
        ])->all();
    }

    /**
     * The scout report on the coming wave and the one after it, and how the enemy will come at what you have built.
     *
     * @param  array<string, mixed>  $next
     * @return array<string, mixed>
     */
    private function scout(SiegeEngine $e, array $next): array
    {
        $rules = $e->rules();
        $paths = $e->paths();
        $forecast = $e->forecast();
        $mutator = fn (?string $id) => $id === null ? null : ['id' => $id, 'name' => $rules->d['mutators'][$id]['name'], 'text' => $rules->d['mutators'][$id]['text']];
        $boss = fn (array $wave) => collect($wave['enemies'])->firstWhere('boss', true)['name'] ?? null;
        $leak = fn (array $enemy) => SiegeRules::leakCost($enemy['tier'], $enemy['boss']);

        $groups = collect($next['enemies'])->groupBy('unit')->map(fn ($g) => [
            'unit' => $g[0]['unit'], 'name' => $g[0]['name'], 'tier' => $g[0]['tier'], 'boss' => $g[0]['boss'], 'count' => count($g),
            'kind' => $g[0]['kind'] ?? 'walk', 'perk' => $g[0]['perk'] ?? null,
            // what the scout reports on each kind: its health and armour, how fast it walks (tiles a second) and what it costs if it gets through
            'hp' => $g[0]['hp'], 'armor' => $g[0]['armor'], 'speed' => round(10 / max(1, $g[0]['move']), 1), 'leak' => $leak($g[0]),
        ])->values()->all();

        // a look one wave further on: where they come from and whether a boss leads them
        $ahead = $e->waveAfter();
        $after = $ahead === null ? null : [
            'wave' => $e->wave + 2, 'lanes' => $ahead['lanes'], 'boss' => $boss($ahead),
            'mutator' => $ahead['mutator'] === null ? null : $rules->d['mutators'][$ahead['mutator']]['name'], 'count' => count($ahead['enemies']),
        ];

        return [
            'wave' => $e->wave + 1,
            'lanes' => $next['lanes'],
            'boss' => $boss($next),
            'mutator' => $mutator($next['mutator']),
            'groups' => $groups,
            'total_hp' => array_sum(array_column($next['enemies'], 'hp')),
            'at_stake' => array_sum(array_map($leak, $next['enemies'])),
            'count' => count($next['enemies']),
            'after' => $after,
            'paths' => array_map(fn (int $lane) => $paths[$lane], $next['lanes']),
            // how each kind of walker will come at it as things stand: its route, the first wall or tower it would have to break, and what the way costs
            'routes' => $forecast['routes'],
            'flow' => $forecast['flow'],
            'special' => $e->specialWarnings($next),
        ];
    }

    /**
     * The table's log, newest first: what each wave did, who came and went, what a vote decided, and the towers that went quiet. Only what
     * everyone is told: never who jammed or skimmed.
     *
     * @return list<array{wave: int, text: string}>
     */
    private function log(Game $game, SiegeEngine $e): array
    {
        $names = $game->seats->pluck('name', 'number');
        $who = fn (int $seat): string => (string) ($names[$seat] ?? "Defender {$seat}");
        $role = fn (string $r): string => $r === 'plant' ? 'a plant' : 'a defender';
        $entries = [];
        foreach ($e->history as $h) {
            $text = "{$h['kills']} defeated".($h['leaked'] > 0 ? ", {$h['leaked']} got through (−{$h['lives_lost']} lives)" : '').'.';
            if (! empty($h['jammed'])) {
                $text .= ' '.(count($h['jammed']) === 1 ? 'A tower went quiet' : count($h['jammed']).' towers went quiet').' at '.implode(', ', $h['jammed']).'.';
            }
            if (! empty($h['expelled'])) {
                $text .= ' '.$who($h['expelled']['seat']).' was voted out, and was '.$role($h['expelled']['role']).'.';
            }
            $entries[] = ['wave' => $h['wave'], 'order' => 1, 'text' => $text];
        }
        foreach ($e->notes as $n) {
            $verb = ['joined' => 'joined the siege', 'left' => 'left the table', 'removed' => 'was taken off the siege by the host'][$n['kind']] ?? $n['kind'];
            $entries[] = ['wave' => $n['wave'], 'order' => 0, 'text' => $who($n['seat']).' '.$verb.'.'];
        }
        usort($entries, fn (array $a, array $b) => [$b['wave'], $b['order']] <=> [$a['wave'], $a['order']]);

        return array_map(fn (array $x) => ['wave' => $x['wave'], 'text' => $x['text']], array_slice($entries, 0, 40));
    }

    /**
     * What a Lapse tells one seat: their own role, the other plants if they are one, how the table has voted, and what a plant has done to them.
     * Nobody is told another seat's role until it is voted out (or the siege ends).
     *
     * @return array<string, mixed>
     */
    private function lapse(SiegeEngine $e, int $seat): array
    {
        $role = $e->roles[$seat] ?? null;

        return [
            'you' => $role,
            'plants' => $role === 'plant' ? array_keys(array_filter($e->roles, fn (string $r) => $r === 'plant')) : null,
            'out' => $e->out,
            'vote_wave' => $e->voteWave(),
            'vote_every' => (int) $e->rules()->d['lapse']['vote_every'],
            'voted' => $e->voted($seat),
            'abstained' => $e->abstained,
            'ghost' => $e->isGhost($seat),
            'ballots' => $e->ballots,
            'sabotage' => $role === 'plant' && ! isset($e->out[$seat]) && ! in_array($seat, $e->sabotaged, true),
            'jammed' => $role === 'plant' ? array_keys($e->jammed) : [],
            'skimmed' => $e->skims[$seat] ?? 0,
            'skim_gold' => (int) $e->rules()->d['lapse']['skim_gold'],
            'expel_bonus' => (int) $e->rules()->d['lapse']['expel_bonus'],
            'out_of_it' => isset($e->out[$seat]),
        ];
    }

    /**
     * The last wave's replay. In a co-op siege the numbers at the top are the viewing defender's own.
     *
     * @return ?array<string, mixed>
     */
    private function lastWave(SiegeEngine $e): ?array
    {
        $last = $e->last;
        if ($last !== null && $e->actor !== 1) {
            // the top numbers are the host's: a defender sees their own (a siege saved with two defenders kept the second's as `gold2`)
            $last['before']['gold'] = $last['before']['golds'][$e->actor] ?? $last['before']['gold2'] ?? $last['before']['gold'];
            $last['earned'] = $last['earned_by'][$e->actor] ?? $last['earned2'] ?? $last['earned'];
            $last['income'] = $last['income_by'][$e->actor] ?? $last['income2'] ?? $last['income'];
        }
        if ($last !== null) {
            // every seat's own numbers were picked above: the table's per-seat purses are nobody else's business
            unset($last['earned_by'], $last['income_by'], $last['before']['golds'], $last['earned2'], $last['income2'], $last['before']['gold2']);
        }

        return $last;
    }

    /**
     * A finished siege, for the page you can share: nothing private (no ids but the game's own, a name only if they signed in).
     *
     * @return array<string, mixed>
     */
    public function result(Game $game, SiegeEngine $e): array
    {
        $rules = $e->rules();
        $name = fn (string $kind): string => match (true) {
            $kind === 'champion' => $this->championName($e->champion),
            $kind === 'post' => $this->championName($e->champion).' Post',
            default => $rules->d['structures'][$kind]['name'] ?? $kind,
        };
        $credit = collect($e->credit)->sortDesc();
        $total = max(1, (int) $credit->sum());
        $leaked = collect($e->last['enemies'] ?? [])->filter(fn (array $en) => ($en['end'][1] ?? null) === 'leaked');
        $mutators = $rules->d['mutators'] ?? [];

        return [
            'uuid' => $game->uuid,
            'who' => $game->seats->first()?->user->name ?? 'A defender',
            'champion' => $this->championName($e->champion),
            'won' => $e->lapse ? $e->side() === 'defenders' : $e->winnerSeat() === 1,
            'lapse' => $e->lapse ? [
                'side' => $e->side(),
                'roles' => collect($e->roles)->map(fn (string $role, int $seat) => ['player' => (string) ($game->seats->firstWhere('number', $seat)->name ?? ''), 'champion' => $this->championName($e->seats()[$seat]['champion']), 'role' => $role, 'out' => isset($e->out[$seat])])->values()->all(),
            ] : null,
            'held' => $e->held(),
            'waves' => $rules->waves(),
            'endless' => $e->endless,
            'daily' => $e->daily,
            'kills' => $e->kills,
            'by_player' => $this->byPlayer($game, $e, $name),
            'credit' => $credit->map(fn (int $dealt, string $kind) => ['name' => $name($kind), 'damage' => $dealt, 'pct' => (int) round($dealt * 100 / $total)])->values()->all(),
            'history' => array_map(fn (array $h) => [...$h, 'mutator' => $h['mutator'] === null ? null : ($mutators[$h['mutator']]['name'] ?? null)], $e->history),
            'leaked' => $leaked->groupBy('name')->map(fn ($g, string $n) => ['name' => $n, 'unit' => $g[0]['unit'], 'count' => count($g), 'kind' => $g[0]['kind']])->values()->all(),
            'boons' => array_map(fn (string $id) => $rules->d['boons'][$id]['name'], $e->boons),
            'advice' => $e->lapse || $e->winnerSeat() === 1 ? [] : $this->advice($e, $leaked, $credit->all()),
        ];
    }

    /**
     * The damage split by defender: each one's total and share, and by kind of shooter (their Champion, the towers they built).
     *
     * @param  callable(string): string  $name
     * @return list<array{seat: int, player: string, champion: string, damage: int, pct: int, kinds: list<array{name: string, damage: int}>}>
     */
    private function byPlayer(Game $game, SiegeEngine $e, callable $name): array
    {
        $total = max(1, array_sum(array_map('array_sum', $e->creditBy)));
        $rows = [];
        foreach ($e->seats() as $seat => $d) {
            $kinds = $e->creditBy[$seat] ?? [];
            arsort($kinds);
            $damage = array_sum($kinds);
            $rows[] = [
                'seat' => $seat,
                'player' => (string) ($game->seats->firstWhere('number', $seat)->name ?? ''),
                'champion' => $this->championName($d['champion']),
                'damage' => $damage,
                'pct' => (int) round($damage * 100 / $total),
                'kinds' => array_map(fn (string $kind, int $dealt) => ['name' => $name($kind), 'damage' => $dealt], array_keys($kinds), array_values($kinds)),
            ];
        }
        usort($rows, fn (array $a, array $b) => $b['damage'] <=> $a['damage']);

        return $rows;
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
