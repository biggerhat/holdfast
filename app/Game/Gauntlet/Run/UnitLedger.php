<?php

namespace App\Game\Gauntlet\Run;

/**
 * What each unit and star level did in a fight, read back from the fight's log, and the running total over a run. Only the player's
 * side (`a`) is counted. What a summoned unit does (damage, kills, healing) is credited to the unit that called it in, however
 * many summons deep; what is done to a summoned unit (damage taken, falling) is not counted, because it is not a unit of the board.
 */
final class UnitLedger
{
    /** @var list<string> */
    public const FIELDS = ['fights', 'damage', 'taken', 'healing', 'shielding', 'kills', 'casts', 'deaths'];

    /** A row of the ledger: a unit at a star level, so a 1-star and a 2-star of the same unit show apart. */
    public static function key(string $unit, int $star): string
    {
        return $unit.':'.$star;
    }

    /**
     * @param  list<array<string, mixed>>  $setup  every unit as the fight began
     * @param  list<array<string, mixed>>  $events
     * @return array<string, array<string, int>> `unit:star` => totals for this fight (`fights` counts the copies of it on the board)
     */
    public static function fromFight(array $setup, array $events, string $side = 'a'): array
    {
        $kind = [];
        $owner = [];
        $out = [];
        foreach ($setup as $u) {
            if ($u['side'] === $side) {
                $kind[$u['id']] = self::key($u['unit'], $u['star'] ?? 1);
                $owner[$u['id']] = $u['id'];
                $out[$kind[$u['id']]] ??= array_fill_keys(self::FIELDS, 0);
                $out[$kind[$u['id']]]['fights']++; // each copy of it on the board is one appearance
            }
        }
        // who gets the credit for a unit id: itself, or the unit it was called in by
        foreach ($events as $e) {
            if (($e['type'] ?? null) === 'spawn' && isset($owner[$e['from'] ?? null])) {
                $owner[$e['id']] = $owner[$e['from']];
            }
        }
        $credit = function (mixed $id, string $field, int $amount) use (&$out, $kind, $owner): void {
            $who = $owner[$id] ?? null;
            if ($who !== null && $amount !== 0) {
                $out[$kind[$who]][$field] += $amount;
            }
        };
        $real = fn (mixed $id): bool => isset($kind[$id]);
        // a shield counts for what it soaked up, credited to whoever last shielded that unit (not for what was handed out)
        $warder = [];
        foreach ($events as $e) {
            $id = $e['id'] ?? null;
            switch ($e['type'] ?? null) {
                case 'damage':
                    $credit($e['from'] ?? null, 'damage', (int) ($e['amount'] ?? 0));
                    if (isset($warder[$id])) {
                        $credit($warder[$id], 'shielding', (int) ($e['absorbed'] ?? 0));
                    }
                    if ($real($id)) {
                        $credit($id, 'taken', (int) ($e['amount'] ?? 0));
                    }
                    break;
                case 'heal':
                    $credit($e['from'] ?? $id, 'healing', empty($e['revive']) ? (int) $e['amount'] : 0);
                    break;
                case 'ward':
                    $warder[$id] = $e['from'] ?? $id;
                    break;
                case 'cast':
                    if ($real($id)) {
                        $credit($id, 'casts', 1);
                    }
                    break;
                case 'death':
                    $credit($e['by'] ?? null, 'kills', 1);
                    if ($real($id)) {
                        $credit($id, 'deaths', 1);
                    }
                    break;
                default:
                    break;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, int>>  $total
     * @param  array<string, array<string, int>>  $fight
     * @return array<string, array<string, int>>
     */
    public static function add(array $total, array $fight): array
    {
        foreach ($fight as $unit => $stats) {
            foreach (self::FIELDS as $field) {
                $total[$unit][$field] = ($total[$unit][$field] ?? 0) + ($stats[$field] ?? 0);
            }
        }

        return $total;
    }
}
