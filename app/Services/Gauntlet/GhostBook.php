<?php

namespace App\Services\Gauntlet;

use App\Game\Board\HexMap;
use App\Game\Gauntlet\Run\OpponentSource;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rand;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use App\Models\Game;
use App\Models\GauntletGhost;
use App\Models\GauntletResult;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The saved boards of other runs, and how a run ends up fighting one. A board is saved as it was when its round was
 * fought; a run in the same round then meets one of the three closest in power that came from a different run.
 */
final class GhostBook implements OpponentSource
{
    /** Boards kept for each round; the oldest go first. */
    public const KEEP_PER_ROUND = 60;

    /** What a board with no rating (a guest's) is taken to be: 12 rounds, in tenths. */
    public const AVERAGE_RATING = 120;

    /** How many of the closest boards a run may be given, one of them by the seed. */
    public const CANDIDATES = 3;

    public function __construct(private readonly UnitRegistry $registry, private readonly Picks $picks) {}

    public function ghost(int $round, int $power, int $seed, ?int $rating = null): ?array
    {
        $rows = GauntletGhost::query()
            ->where('round', $round)
            ->where('seed', '!=', $seed)
            // players of a like rating first (a board with no rating counts as an average player), then the closest in power
            ->when($rating !== null, fn ($q) => $q->orderByRaw('abs(coalesce(rating, ?) - ?)', [self::AVERAGE_RATING, $rating]))
            // power is an unsigned column: subtracting a bigger number from it overflows on MySQL, so never go below zero
            ->orderByRaw('case when power >= ? then power - ? else ? - power end', [$power, $power, $power])
            ->orderBy('id')
            ->limit(self::CANDIDATES * 3)
            ->get()
            ->filter(fn (GauntletGhost $g) => $this->playable($g))
            ->values()
            ->take(self::CANDIDATES);
        if ($rows->isEmpty()) {
            return null;
        }
        $pick = $rows[Rand::draw($seed, $round * 100 + 7, $rows->count())];

        return $this->shape($pick);
    }

    /** @return array{label: string, units: list<array<string, mixed>>, walls: list<string>, ghost: int} a saved board as the other side sees it */
    private function shape(GauntletGhost $pick): array
    {
        return [
            'label' => $this->label($pick),
            'units' => array_map(
                fn (array $u) => ['unit' => $u['unit'], 'hex' => self::mirror($u['hex']), 'star' => $u['star']] + (($u['items'] ?? []) === [] ? [] : ['items' => $u['items']]),
                $pick->units,
            ),
            'walls' => array_map(self::mirrorEdge(...), $pick->walls),
            'ghost' => $pick->id,
        ];
    }

    public function rivals(int $count, int $seed, ?int $rating = null): array
    {
        // the runs of players like this one that got furthest, a different few for every seed
        $games = GauntletGhost::query()->where('seed', '!=', $seed)->whereNotNull('game_id')->selectRaw('game_id, max(round) as rounds')->groupBy('game_id')
            ->when($rating !== null, fn ($q) => $q->orderByRaw('abs(coalesce(max(rating), ?) - ?)', [self::AVERAGE_RATING, $rating]))
            ->orderByDesc('rounds')->orderBy('game_id')->limit(self::CANDIDATES * 8)->pluck('game_id')->all();
        usort($games, fn (int $a, int $b) => [Rand::key($seed.'|rival|'.$a), $a] <=> [Rand::key($seed.'|rival|'.$b), $b]);
        $out = [];
        foreach ($games as $game) {
            $row = GauntletGhost::query()->where('game_id', $game)->orderByDesc('round')->first();
            if ($row === null || ! $this->playable($row)) {
                continue;
            }
            $out[] = ['game' => $game, 'name' => $row->name, 'commander' => $row->picks ? ($this->picks->find('commanders', $row->picks['commander'])['name'] ?? null) : null];
            if (count($out) >= $count) {
                break;
            }
        }

        return $out;
    }

    public function rival(int $game, int $round): ?array
    {
        $row = GauntletGhost::query()->where('game_id', $game)->where('round', $round)->first();

        return $row === null || ! $this->playable($row) ? null : $this->shape($row);
    }

    /**
     * How the boards this run fought with did against other runs, by round.
     *
     * @return list<array{round: int, fights: int, wins: int, watch: bool}>
     */
    public function record(Game $game): array
    {
        return GauntletGhost::query()->where('game_id', $game->id)->where('fights', '>', 0)->orderBy('round')->selectRaw('round, fights, wins, (last_fight is not null) as watch')->get()
            ->map(fn (GauntletGhost $g) => ['round' => $g->round, 'fights' => $g->fights, 'wins' => $g->wins, 'watch' => (bool) $g->getAttribute('watch')])->all();
    }

    /** React to what a run just did: keep the board it fought with, and the result when it ended. @param  list<\App\Game\Engine\Event>  $events */
    public function observe(Game $game, array $events): void
    {
        if ($game->game_type !== Game::TYPE_GAUNTLET) {
            return;
        }
        $seat = $game->seats()->first();
        $name = $seat?->user_id ? (string) $seat->name : 'A guest';
        foreach ($events as $event) {
            if ($event->type === 'snapshot' && $event->data['units'] !== []) {
                $this->keep($game, $name, $seat?->user_id, $event->data);
            } elseif ($event->type === 'fight' && ($event->data['ghost'] ?? null) !== null) {
                // the board that was met: it won if the run lost, and a draw is neither; its owner can watch the latest of these fights
                GauntletGhost::query()->whereKey($event->data['ghost'])->increment('fights', 1, $event->data['winner'] === 'b' ? ['wins' => DB::raw('wins + 1')] : []);
                $this->keepFight($event->data['ghost'], $name, $event->data);
            } elseif ($event->type === 'run_end') {
                GauntletResult::query()->updateOrCreate(['game_id' => $game->id], [
                    'user_id' => $seat?->user_id, 'name' => $name, 'rounds' => $event->data['round'], 'won' => $event->data['status'] === 'won',
                    'hp' => $event->data['hp'], 'picks' => $game->state['picks'] ?? null, 'difficulty' => $game->state['difficulty'] ?? null,
                    'daily' => $game->state['daily'] ?? null,
                ]);
            }
        }
    }

    /** @param  array<string, mixed>  $data */
    private function keepFight(int $ghost, string $challenger, array $data): void
    {
        $fight = ['round' => $data['round'], 'challenger' => $challenger, 'winner' => $data['winner'], 'walls' => $data['walls'], 'setup' => $data['setup'], 'events' => $data['events']];
        GauntletGhost::query()->whereKey($ghost)->update(['last_fight' => base64_encode((string) gzcompress(json_encode($fight, JSON_THROW_ON_ERROR), 6))]);
    }

    /**
     * The latest fight someone had against this run's board in a round, as the board's owner watches it: side `a` is the challenger,
     * side `b` the board. Null when no one has met it.
     *
     * @return ?array{round: int, challenger: string, winner: string, walls: list<string>, setup: list<array<string, mixed>>, events: list<array<string, mixed>>}
     */
    public function fightOf(Game $game, int $round): ?array
    {
        $raw = GauntletGhost::query()->where('game_id', $game->id)->where('round', $round)->value('last_fight');
        $json = $raw === null ? false : @gzuncompress((string) base64_decode($raw, true));

        return $json === false ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param  array<string, mixed>  $data */
    private function keep(Game $game, string $name, ?int $userId, array $data): void
    {
        GauntletGhost::query()->updateOrCreate(['game_id' => $game->id, 'round' => $data['round']], [
            'seed' => $data['seed'], 'user_id' => $userId, 'name' => $name, 'power' => $data['power'], 'rating' => GauntletResult::rating($userId),
            'units' => $data['units'], 'walls' => $data['walls'], 'picks' => $data['picks'],
        ]);
        $excess = GauntletGhost::query()->where('round', $data['round'])->orderByDesc('id')->skip(self::KEEP_PER_ROUND)->take(PHP_INT_MAX)->pluck('id');
        if ($excess->isNotEmpty()) {
            GauntletGhost::query()->whereIn('id', $excess)->delete();
        }
    }

    /** A board whose units the game still knows (the unit list may have changed since it was saved). */
    private function playable(GauntletGhost $ghost): bool
    {
        try {
            foreach ($ghost->units as $u) {
                $this->registry->unit($u['unit']);
            }
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    private function label(GauntletGhost $ghost): string
    {
        $commander = $ghost->picks ? ($this->picks->find('commanders', $ghost->picks['commander'])['name'] ?? null) : null;

        return $ghost->name.($commander ? " ({$commander})" : '');
    }

    /** A tile as the other side sees it: the arena is point-symmetric about its centre. */
    public static function mirror(string $key): string
    {
        $h = Hex::fromKey($key);

        return (new Hex(-$h->q, -$h->r))->key();
    }

    public static function mirrorEdge(string $edge): string
    {
        [$a, $b] = array_map(Hex::fromKey(...), explode('|', $edge));

        return HexMap::edgeKey(new Hex(-$a->q, -$a->r), new Hex(-$b->q, -$b->r));
    }
}
