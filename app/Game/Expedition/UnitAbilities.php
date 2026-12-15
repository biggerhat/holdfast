<?php

namespace App\Game\Expedition;

/**
 * A Gauntlet unit's ability as an Expedition one: the unit's own ability (its name, and what its effects do) read as one of the
 * Skirmish kinds, so recruits and enemies have something to use besides the plain attack. A charge becomes a leap that hits
 * everyone it lands beside, a pull drags, a stun or a slow roots, a heal or ward mends an ally, a long gun takes an aimed shot,
 * a melee area hit slams, and anything else that only hurts is a single strike (with a drain when the unit has one).
 */
final class UnitAbilities
{
    /**
     * @param  array<string, mixed>  $unit  a Gauntlet unit (or beast) from the registry
     * @return ?array{kind: string, name: string, target: string, range: int, amount: int, cooldown: int, text: string, heal?: int}
     */
    public static function for(array $unit): ?array
    {
        $ab = $unit['ability'] ?? null;
        if (! is_array($ab) || ($ab['effects'] ?? []) === []) {
            return null;
        }
        $types = array_map(fn (array $e) => $e['type'], $ab['effects']);
        $has = fn (string ...$t) => array_intersect($t, $types) !== [];
        $range = max(1, (int) ($unit['stats']['range'] ?? 1));
        $damage = 0;
        foreach ($ab['effects'] as $e) {
            if (in_array($e['type'], ['damage', 'dot', 'wound'], true)) {
                $damage += (int) ($e['amount'] ?? 0);
            }
        }
        $hits = max(3, (int) round($damage / 38));
        $name = (string) $ab['name'];
        $area = collect($ab['effects'])->contains(fn (array $e) => $e['type'] === 'damage' && in_array($e['to'] ?? '', ['enemies_near_target', 'enemies_chain'], true));

        if ($has('dash')) {
            return self::make('dive', $name, 'tile', 3, $hits, 3, "Leaps to an empty tile within 3 and hits every enemy beside it for {$hits}.");
        }
        if ($has('pull')) {
            return self::make('pull', $name, 'enemy', 3, max(2, $hits - 1), 3, 'Pulls an enemy within 3 up to 2 tiles toward it, then '.max(2, $hits - 1).' damage.');
        }
        if ($damage > 0 && $has('stun', 'slow')) {
            $r = max(2, $range);

            return self::make('entangle', $name, 'enemy', $r, max(2, $hits - 1), 3, "Hits an enemy within {$r} for ".max(2, $hits - 1).' and it cannot move on its next turn.');
        }
        if ($damage === 0) {
            $heal = (int) ($unit['tier'] ?? 1) >= 3 ? 4 : 3;

            return self::make('mend', $name, 'ally', 2, $heal, 2, "Heals a wounded ally within 2 (itself too) for {$heal}.");
        }
        if ($has('vamp', 'heal')) {
            $r = max(2, $range + 1);

            return [...self::make('haunt', $name, 'enemy', $r, $hits, 3, "{$hits} damage to an enemy within {$r}, and it heals 2."), 'heal' => 2];
        }
        if ($range >= 4) {
            return self::make('aimed', $name, 'enemy', 5, $hits + 1, 3, 'Takes an aimed shot at an enemy within 5 for '.($hits + 1).', if it has not moved this turn.');
        }
        if ($area && $range <= 2) {
            return self::make('slam', $name, 'self', 1, $hits, 3, "{$hits} damage to every enemy beside it.");
        }
        $r = max(2, $range + 1);

        return [...self::make('haunt', $name, 'enemy', $r, $hits, 3, "{$hits} damage to an enemy within {$r}."), 'heal' => 0];
    }

    /** @return array{kind: string, name: string, target: string, range: int, amount: int, cooldown: int, text: string} */
    private static function make(string $kind, string $name, string $target, int $range, int $amount, int $cooldown, string $text): array
    {
        return ['kind' => $kind, 'name' => $name, 'target' => $target, 'range' => $range, 'amount' => $amount, 'cooldown' => $cooldown, 'text' => $text];
    }
}
