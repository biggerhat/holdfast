<?php

namespace App\Game\Sim;

use App\Game\Board\Maps;
use App\Game\Cards\CardRegistry;
use App\Game\Engine\Deployment;
use App\Game\Engine\GameMatch;
use App\Game\Hex\Hex;
use App\Game\Rules\RuleSet;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Two bots with different weights play the same deals, once each way round, so luck of the draw and of the seat cancels
 * out and what is left is which weights play better.
 */
final class Duel
{
    /**
     * @param  array<string, float>  $a
     * @param  array<string, float>  $b
     * @return array{a: int, b: int, draws: int, first_won: int, games: int}
     */
    public static function run(array $a, array $b, int $pairs, int $seed, string $map = 'mixed', string $style = 'expand', ?string $styleB = null, string $levelA = 'normal', string $levelB = 'normal', int $cap = 60, bool $deploy = false, array $ruleOverrides = []): array
    {
        $registry = CardRegistry::default();
        $ids = array_map(fn ($k) => $registry->componentIds($k), ['champions', 'coaches', 'sponsors']);
        $mapNames = array_keys(Maps::NAMES);
        $score = ['a' => 0, 'b' => 0, 'draws' => 0, 'first_won' => 0, 'games' => 0];
        for ($g = 0; $g < $pairs; $g++) {
            $rng = new Randomizer(new Mt19937($seed + $g));
            $load = [];
            for ($seat = 1; $seat <= 2; $seat++) {
                $load[$seat] = array_map(fn ($list) => $list[$rng->getInt(0, count($list) - 1)], $ids);
            }
            $thisMap = $map === 'mixed' ? $mapNames[$g % count($mapNames)] : $map;
            foreach ([0, 1] as $swap) {
                $stats = [];
                $decks = [];
                foreach ([1, 2] as $seat) {
                    $stats[$seat] = $registry->championStats($load[$seat][0]);
                    $decks[$seat] = $registry->buildDeck(...$load[$seat]);
                }
                $rules = RuleSet::default([...$ruleOverrides, 'map' => $thisMap, 'mapSeed' => $seed + $g]);
                $order = [1, 2];
                $deployed = null;
                if ($deploy) {
                    // each bot in turn takes a start tile on the edge, then the turn order is drawn
                    [$board] = GameMatch::layoutBoard($rules, 2);
                    $dRng = new Randomizer(new Mt19937($seed * 17 + $g * 2 + $swap));
                    $taken = [];
                    foreach ($dRng->shuffleArray([1, 2]) as $s) {
                        $taken[$s] = Deployment::botChoice($board, $taken, $s, $dRng);
                    }
                    $deployed = array_map(Hex::fromKey(...), $taken);
                    $order = $dRng->shuffleArray([1, 2]);
                }
                [$m] = GameMatch::start($rules, $order, $stats, $decks, $registry, new Randomizer(new Mt19937($seed + $g)), $deployed);
                $first = $m->activePlayerId();
                $botRng = new Randomizer(new Mt19937($seed * 31 + $g * 2 + $swap));
                $aSeat = $swap === 0 ? 1 : 2;
                $bots = [
                    $aSeat => new Bot($botRng, $style, $levelA, $a),
                    3 - $aSeat => new Bot($botRng, $styleB ?? $style, $levelB, $b),
                ];
                $steps = 0;
                while (! $m->isFinished() && $m->round <= $cap && $steps++ < 5000) {
                    $actor = $m->pending !== null ? $m->reactionResponder() : $m->activePlayerId();
                    if (! $bots[$actor]->act($m)) {
                        break;
                    }
                }
                $winner = $m->winner;
                if ($winner === null) {
                    [$x, $y] = [$m->board->countOwnedBy(1), $m->board->countOwnedBy(2)];
                    $winner = $x === $y ? null : ($x > $y ? 1 : 2);
                }
                $winner === null ? $score['draws']++ : $score[$winner === $aSeat ? 'a' : 'b']++;
                $score['games']++;
                $score['first_won'] += $winner === $first ? 1 : 0;
            }
        }

        return $score;
    }
}
