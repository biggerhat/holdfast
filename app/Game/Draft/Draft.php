<?php

namespace App\Game\Draft;

use App\Game\Engine\RuleViolation;
use Random\Randomizer;

/**
 * The pick order and bookkeeping of a draft, as plain data (it is stored on the game).
 *
 * Seats are put in a random order. Champions are picked in that order, so the last to pick a Champion picks the first
 * Coach, and Coaches run backwards through the order. The last Coach picker then picks the first Sponsor, again going
 * backwards from them, so Sponsors run in the original order. Nothing may be picked twice, and every pick is public.
 *
 * @phpstan-type State array{order: list<int>, step: int, picks: array{champion: array<int, string>, coach: array<int, string>, sponsor: array<int, string>}}
 */
final class Draft
{
    public const STAGES = ['champion', 'coach', 'sponsor'];

    /** The plural catalogue key of each stage. */
    public const KINDS = ['champion' => 'champions', 'coach' => 'coaches', 'sponsor' => 'sponsors'];

    /** @param  list<int>  $seats @return State */
    public static function begin(array $seats, Randomizer $rng = new Randomizer): array
    {
        return ['order' => array_values($rng->shuffleArray($seats)), 'step' => 0, 'picks' => ['champion' => [], 'coach' => [], 'sponsor' => []]];
    }

    /** @param  State  $d */
    public static function total(array $d): int
    {
        return count($d['order']) * 3;
    }

    /** @param  State  $d */
    public static function complete(array $d): bool
    {
        return $d['step'] >= self::total($d);
    }

    /** @param  State  $d */
    public static function stage(array $d): ?string
    {
        return self::complete($d) ? null : self::STAGES[intdiv($d['step'], count($d['order']))];
    }

    /** The seat whose turn it is to pick, or null once the draft is over. @param  State  $d */
    public static function picker(array $d): ?int
    {
        if (self::complete($d)) {
            return null;
        }
        $n = count($d['order']);
        $i = $d['step'] % $n;

        return $d['order'][intdiv($d['step'], $n) === 1 ? $n - 1 - $i : $i];
    }

    /** What may still be picked at this stage. @param  State  $d  @param  list<string>  $all every id of the stage's kind @return list<string> */
    public static function available(array $d, array $all): array
    {
        $stage = self::stage($d);

        return $stage === null ? [] : array_values(array_diff($all, $d['picks'][$stage]));
    }

    /**
     * @param  State  $d
     * @param  list<string>  $all  every id of the current stage's kind
     * @return State
     */
    public static function pick(array $d, int $seat, string $id, array $all): array
    {
        if (self::complete($d)) {
            throw new RuleViolation('The draft is over.');
        }
        if (self::picker($d) !== $seat) {
            throw new RuleViolation('It is not your pick.');
        }
        if (! in_array($id, $all, true)) {
            throw new RuleViolation('That is not something you can pick.');
        }
        $stage = self::stage($d);
        if (in_array($id, $d['picks'][$stage], true)) {
            throw new RuleViolation('Someone already picked that.');
        }
        $d['picks'][$stage][$seat] = $id;
        $d['step']++;

        return $d;
    }
}
