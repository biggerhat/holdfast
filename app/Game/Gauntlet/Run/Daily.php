<?php

namespace App\Game\Gauntlet\Run;

/**
 * The daily run: one seed a day, and with it one team, one modifier and one table, the same for everyone who plays it.
 * Everything a run deals comes from its seed, so the same choices meet the same shops; only the player's choices differ.
 * Days are UTC dates (`Y-m-d`).
 */
final class Daily
{
    /** Every daily run is played against this table. */
    public const DIFFICULTY = 'normal';

    public static function today(): string
    {
        return now('UTC')->toDateString();
    }

    public static function seed(string $date): int
    {
        // 44 bits: the size of seed an ordinary run is given, so nothing downstream sees a larger one
        return (int) hexdec(substr(Rand::key("daily|{$date}"), 0, 11));
    }

    /** @return array{commander: string, coach: string, sponsor: string} the day's team, drawn from its seed */
    public static function picks(string $date, ?Picks $picks = null): array
    {
        $picks ??= Picks::default();
        $seed = self::seed($date);
        $out = [];
        foreach (['commander' => 'commanders', 'coach' => 'coaches', 'sponsor' => 'sponsors'] as $slot => $kind) {
            $ids = $picks->ids($kind);
            $out[$slot] = $ids[Rand::draw($seed, 900 + count($out), count($ids))];
        }

        return $out;
    }
}
