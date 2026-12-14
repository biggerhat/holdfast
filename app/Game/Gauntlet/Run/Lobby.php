<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;

/**
 * The seven other players of a run. A rival is either a saved run of someone else (a ghost, whose board is the one that run
 * had in each round) or a made-up player (`BotBoard` at a strength of its own). The same seven stay for the whole run, in the
 * same order, so the standings mean something. Everything here is a pure function of the run's seed and the round.
 */
final class Lobby
{
    public const RIVALS = 7;

    /** The made-up players' names. */
    private const NAMES = ['Mira', 'Dax', 'Orla', 'Brandt', 'Ilse', 'Tobin', 'Vesna', 'Kade', 'Sunniva', 'Hollis', 'Rue', 'Cass', 'Jarek', 'Nell', 'Osric', 'Tamsin', 'Lior', 'Pike', 'Wren', 'Zeke'];

    /**
     * @param  list<array{id: string, name: string}>  $commanders
     * @return list<array<string, mixed>>
     */
    public static function create(int $seed, ?OpponentSource $source, array $commanders, ?int $rating = null): array
    {
        $rivals = [];
        foreach ($source?->rivals(self::RIVALS, $seed, $rating) ?? [] as $found) {
            $rivals[] = ['kind' => 'ghost', 'game' => $found['game'], 'name' => $found['name'], 'commander' => $found['commander']];
        }
        // two runs by the same name (two guests) are told apart
        $seen = [];
        foreach ($rivals as &$r) {
            $seen[$r['name']] = ($seen[$r['name']] ?? 0) + 1;
            if ($seen[$r['name']] > 1) {
                $r['name'] .= ' '.$seen[$r['name']];
            }
        }
        unset($r);
        $taken = [];
        for ($i = count($rivals); $i < self::RIVALS; $i++) {
            $try = 0;
            do {
                $name = self::NAMES[Rand::draw($seed, 700 + $i * 31 + $try++, count(self::NAMES))];
            } while (in_array($name, $taken, true) || in_array($name, array_column($rivals, 'name'), true));
            $taken[] = $name;
            $rivals[] = ['kind' => 'bot', 'game' => null, 'name' => $name, 'commander' => $commanders[Rand::draw($seed, 800 + $i, count($commanders))]['name'] ?? null];
        }
        foreach ($rivals as $i => &$r) {
            $r += ['id' => $i + 1, 'seed' => $seed + 104729 * ($i + 1), 'scale' => 100 + Rand::draw($seed, 900 + $i, 31), 'hp' => Rules::START_HP, 'out' => null, 'wins' => 0, 'losses' => 0];
        }

        return $rivals;
    }

    /**
     * Names for $count made-up players (none of them in $taken), drawn from the seed.
     *
     * @param  list<string>  $taken
     * @return list<string>
     */
    public static function names(int $seed, int $count, array $taken = []): array
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $try = 0;
            do {
                $name = self::NAMES[Rand::draw($seed, 700 + $i * 31 + $try++, count(self::NAMES))];
            } while (in_array($name, $taken, true) || in_array($name, $out, true));
            $out[] = $name;
        }

        return $out;
    }

    /** How a rival is shown: its name, and the Commander it plays. */
    public static function label(array $rival): string
    {
        return $rival['name'].($rival['commander'] ? " ({$rival['commander']})" : '');
    }

    /**
     * Who fights whom this round: pairs of ids, 0 being the player. With an odd number left, one has no one to fight (a null).
     * In a boss round the player fights the boss, so only the rivals are paired. The player does not meet $avoid (last
     * round's opponent) again while there is someone else to fight.
     *
     * @param  list<array<string, mixed>>  $rivals
     * @return list<array{0: int, 1: ?int}>
     */
    public static function pairs(array $rivals, int $seed, int $round, bool $playerIn, ?int $avoid = null): array
    {
        $ids = array_column(array_filter($rivals, fn (array $r) => $r['out'] === null), 'id');
        if ($playerIn) {
            $ids[] = 0;
        }
        sort($ids);
        usort($ids, fn (int $a, int $b) => [Rand::key($seed.'|'.$round.'|'.$a), $a] <=> [Rand::key($seed.'|'.$round.'|'.$b), $b]);
        $me = array_search(0, $ids, true);
        if ($me !== false && $avoid !== null && ($ids[$me ^ 1] ?? null) === $avoid) {
            // swap the rematch with someone from another full pair (an odd one out would leave the player with no one)
            $full = count($ids) - count($ids) % 2;
            for ($j = 0; $j < $full; $j++) {
                if (intdiv($j, 2) !== intdiv($me, 2)) {
                    [$ids[$me ^ 1], $ids[$j]] = [$ids[$j], $ids[$me ^ 1]];
                    break;
                }
            }
        }
        $pairs = [];
        for ($i = 0; $i < count($ids); $i += 2) {
            $pairs[] = [$ids[$i], $ids[$i + 1] ?? null];
        }

        return $pairs;
    }

    /**
     * The board a rival has this round, on side B, or null when a ghost's run never reached the round.
     *
     * @param  array<string, mixed>  $rival
     * @return ?array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>}
     */
    public static function board(array $rival, int $round, UnitRegistry $registry, ?OpponentSource $source): ?array
    {
        if ($rival['kind'] === 'ghost') {
            $board = $source?->rival($rival['game'], $round);

            return $board === null ? null : [...$board, 'label' => self::label($rival)];
        }
        $board = BotBoard::build($rival['seed'], $round, $registry, $rival['scale']);

        return [...$board, 'label' => self::label($rival)];
    }

    /** A tile seen from the other side of the arena. */
    public static function mirrorKey(string $key): string
    {
        $hex = Hex::fromKey($key);

        return (new Hex(-$hex->q, -$hex->r))->key();
    }

    /**
     * A played fight as the other side saw it: sides swapped, every tile mirrored, the winner the other way round. The log is a record,
     * not a new fight, so both players watch the one that was played (unit ids and times are unchanged).
     *
     * @param  list<array<string, mixed>>  $setup
     * @param  list<array<string, mixed>>  $events
     * @return array{setup: list<array<string, mixed>>, events: list<array<string, mixed>>}
     */
    public static function mirrorFight(array $setup, array $events): array
    {
        $side = fn (string $s) => $s === 'a' ? 'b' : ($s === 'b' ? 'a' : $s);
        $tile = fn (array $row, string ...$keys) => array_reduce($keys, fn (array $r, string $k) => isset($r[$k]) ? [...$r, $k => self::mirrorKey($r[$k])] : $r, $row);

        return [
            'setup' => array_map(fn (array $u) => [...$tile($u, 'hex'), 'side' => $side($u['side'])], $setup),
            'events' => array_map(function (array $e) use ($side, $tile) {
                // `from` is a tile only for a move or a displacement (in a hit it is the unit that struck)
                $e = match ($e['type'] ?? null) {
                    'move', 'displace' => $tile($e, 'from', 'to'),
                    'spawn' => $tile($e, 'hex'),
                    default => $e,
                };
                if (isset($e['side'])) {
                    $e['side'] = $side($e['side']);
                }
                if (($e['type'] ?? null) === 'end' && isset($e['winner'])) {
                    $e['winner'] = $side($e['winner']);
                }

                return $e;
            }, $events),
        ];
    }

    /** A board seen from the other side of the arena (the arena is point-symmetric about its centre). @param  array<string, mixed>  $board @return array<string, mixed> */
    public static function flip(array $board): array
    {
        $mirror = fn (string $key) => self::mirrorKey($key);
        $units = array_map(fn (array $u) => [...$u, 'hex' => $mirror($u['hex'])], $board['units']);
        $walls = array_map(function (string $edge) use ($mirror) {
            [$a, $b] = explode('|', $edge);
            $x = [$mirror($a), $mirror($b)];
            sort($x);

            return implode('|', $x);
        }, $board['walls'] ?? []);

        return [...$board, 'units' => $units, 'walls' => $walls];
    }

    /**
     * The table: everyone, best first. Still in beats out; those who went out later beat those who went out sooner; then health, then wins.
     *
     * @param  list<array<string, mixed>>  $rivals
     * @param  array{hp: int, out: ?int, wins: int, losses: int, name: string}  $you
     * @return list<array{id: int, name: string, you: bool, hp: int, out: ?int, wins: int, losses: int, kind: string}>
     */
    public static function standings(array $rivals, array $you): array
    {
        $rows = [['id' => 0, 'name' => $you['name'], 'you' => true, 'hp' => $you['hp'], 'out' => $you['out'], 'wins' => $you['wins'], 'losses' => $you['losses'], 'kind' => 'you']];
        foreach ($rivals as $r) {
            $rows[] = ['id' => $r['id'], 'name' => self::label($r), 'you' => false, 'hp' => $r['hp'], 'out' => $r['out'], 'wins' => $r['wins'], 'losses' => $r['losses'], 'kind' => $r['kind']];
        }
        usort($rows, fn (array $a, array $b) => [$b['out'] ?? PHP_INT_MAX, $b['hp'], $b['wins'], $a['id']] <=> [$a['out'] ?? PHP_INT_MAX, $a['hp'], $a['wins'], $b['id']]);

        return $rows;
    }
}
