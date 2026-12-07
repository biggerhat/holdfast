<?php

namespace App\Game\Engine;

use App\Game\Board\Board;
use App\Game\Board\Terrain;
use App\Game\Hex\Hex;
use Random\Randomizer;

/**
 * Choosing where to start. A Champion may deploy on any edge tile of the board that it can stand on and that is not
 * within two tiles of another Champion's tile. Players choose one after another, in the open; the turn order is drawn
 * afterwards, so choosing first or last gives no claim on moving first.
 */
final class Deployment
{
    /** Closest two starting tiles may be: not within 2 tiles of each other. */
    public const MIN_DISTANCE = 3;

    /** @return list<string> keys of the tiles on the outer edge: next to ground that is off the board, not to an inner hole */
    public static function edge(Board $board): array
    {
        $cells = $board->grid->cells();
        $reach = 2;
        foreach ($cells as $c) {
            $reach = max($reach, (new Hex(0, 0))->distanceTo($c) + 2);
        }
        $outside = [];
        $queue = [];
        foreach ((new Hex(0, 0))->within($reach) as $h) {
            if ((new Hex(0, 0))->distanceTo($h) === $reach) {
                $outside[$h->key()] = true;
                $queue[] = $h;
            }
        }
        while ($queue) {
            $h = array_pop($queue);
            foreach ($h->neighbors() as $n) {
                if (isset($outside[$n->key()]) || $board->grid->contains($n) || (new Hex(0, 0))->distanceTo($n) > $reach) {
                    continue;
                }
                $outside[$n->key()] = true;
                $queue[] = $n;
            }
        }
        $edge = [];
        foreach ($cells as $c) {
            foreach ($c->neighbors() as $n) {
                if (isset($outside[$n->key()])) {
                    $edge[] = $c->key();
                    break;
                }
            }
        }

        return $edge;
    }

    /**
     * Tiles a player may still choose.
     *
     * @param  array<int, string>  $taken  seat => hex key, for the seats that have chosen
     * @return list<string>
     */
    public static function legal(Board $board, array $taken, int $seat): array
    {
        $others = array_map(Hex::fromKey(...), array_values(array_diff_key($taken, [$seat => true])));

        return array_values(array_filter(self::edge($board), function (string $key) use ($board, $others) {
            $hex = Hex::fromKey($key);
            if ($board->terrainAt($hex) === Terrain::Mountain || ! $board->isClaimable($hex)) {
                return false;
            }
            foreach ($others as $o) {
                if ($o->distanceTo($hex) < self::MIN_DISTANCE) {
                    return false;
                }
            }

            return true;
        }));
    }

    /** A bot heads for the objectives: the legal tile closest to the Reactor Core or an Energy Well, with a little luck. */
    public static function botChoice(Board $board, array $taken, int $seat, Randomizer $rng): string
    {
        $legal = self::legal($board, $taken, $seat);
        $goals = [...$board->tilesOf(Terrain::ReactorCore), ...$board->tilesOf(Terrain::EnergyWell)];
        $scored = [];
        foreach ($legal as $key) {
            $hex = Hex::fromKey($key);
            $near = $goals === [] ? 0 : min(array_map(fn (Hex $g) => $hex->distanceTo($g), $goals));
            $scored[$key] = $near + $rng->getInt(0, 2);
        }
        asort($scored);

        return array_key_first($scored) ?? throw new RuleViolation('There is no room left to deploy.');
    }
}
