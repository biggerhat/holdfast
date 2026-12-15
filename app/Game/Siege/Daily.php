<?php

namespace App\Game\Siege;

use App\Game\Gauntlet\Run\Rand;

/**
 * The daily siege: one seed a day, so one Champion and one set of waves for everyone, one try each. The score is the waves
 * held, then the enemies slain (the daily is endless). Days are UTC dates (`Y-m-d`).
 */
final class Daily
{
    public static function today(): string
    {
        return now('UTC')->toDateString();
    }

    public static function seed(string $date): int
    {
        return (int) hexdec(substr(Rand::key("siege-daily|{$date}"), 0, 11));
    }

    public static function champion(string $date, ?SiegeRules $rules = null): string
    {
        $ids = ($rules ?? SiegeRules::default())->championIds();

        return $ids[Rand::draw(self::seed($date), 77, count($ids))];
    }
}
