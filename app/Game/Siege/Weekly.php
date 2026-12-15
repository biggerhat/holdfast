<?php

namespace App\Game\Siege;

use App\Game\Gauntlet\Run\Rand;

/**
 * The weekly siege: one seed and one rule twist (`siege.json` `challenges`) for a whole ISO week (Monday to Sunday, UTC),
 * the same for everyone, with the Champion your own choice. A few tries a week; the best counts.
 */
final class Weekly
{
    public const TRIES = 3;

    public static function week(): string
    {
        return now('UTC')->format('o-\\WW');
    }

    public static function seed(string $week): int
    {
        return (int) hexdec(substr(Rand::key("siege-weekly|{$week}"), 0, 11));
    }

    public static function challengeId(string $week, ?SiegeRules $rules = null): string
    {
        $ids = array_keys(($rules ?? SiegeRules::default())->d['challenges']);

        return $ids[Rand::draw(self::seed($week), 78, count($ids))];
    }

    /** @return array{name: string, text: string, rules: array<string, mixed>} */
    public static function challenge(string $week): array
    {
        return SiegeRules::default()->d['challenges'][self::challengeId($week)];
    }

    /** The rules a weekly siege is played by: the usual ones with the week's twist. */
    public static function rules(string $week): SiegeRules
    {
        return SiegeRules::default()->with(self::challenge($week)['rules']);
    }
}
