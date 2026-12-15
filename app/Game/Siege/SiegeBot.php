<?php

namespace App\Game\Siege;

use App\Game\Contracts\BotDriver;
use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

/**
 * A plain Siege player, for tuning (`holdfast:siege`) and to play on when a clock runs out: the Champion and Towers where
 * they cover the most of the enemy's way in, a Depot early, then upgrades. `$level` 'none' only places the Champion.
 */
final class SiegeBot implements BotDriver
{
    /** @var list<Event> */
    private array $events = [];

    /** The structures that shoot. */
    public const SHOOTERS = ['tower', 'frost', 'mortar', 'arc'];

    /** @param  string  $level  'normal', 'maze', 'none', 'mix' (every kind of shooter in turn) or 'only-<kind>' (just that shooter) */
    public function __construct(public readonly string $level = 'normal') {}

    /** Which shooter to build as the `$n`th. */
    private function shooter(int $n): string
    {
        if (str_starts_with($this->level, 'only-')) {
            return substr($this->level, 5);
        }

        return $this->level === 'mix' ? self::SHOOTERS[$n % count(self::SHOOTERS)] : 'tower';
    }

    public function act(GameEngine $engine): bool
    {
        if (! $engine instanceof SiegeEngine || $engine->isFinished()) {
            return false;
        }
        if ($engine->offer !== null) {
            array_push($this->events, ...$engine->act(1, ['type' => 'pick_boon', 'boon' => $engine->offer[0]]));
        }
        $this->spend($engine);
        if (! $engine->armed && $engine->abilityCd === 0 && $engine->championHex !== null && $this->level !== 'none') {
            array_push($this->events, ...$engine->act(1, ['type' => 'arm_ability']));
        }
        array_push($this->events, ...$engine->act(1, ['type' => 'start_wave']));

        return true;
    }

    public function step(GameEngine $engine): bool
    {
        return $this->act($engine);
    }

    public function takeEvents(): array
    {
        [$out, $this->events] = [$this->events, []];

        return $out;
    }

    private function spend(SiegeEngine $e): void
    {
        $paths = $e->paths();
        if ($e->championHex === null) {
            $range = (int) $e->rules()->champion($e->champion)['range'];
            $this->try($e, ['type' => 'place', 'hex' => $this->best($e, $paths, $range)]);
        }
        if ($this->level === 'none') {
            return;
        }
        if ($this->level === 'maze') {
            $this->maze($e);
        }
        if ($this->level === 'posts') {
            // for measuring: two Champion's Posts first, where the Champion would stand
            for ($i = 0; $i < 2; $i++) {
                $this->try($e, ['type' => 'build', 'kind' => 'post', 'hex' => $this->best($e, $paths, (int) $e->rules()->champion($e->champion)['range'])]);
            }
        }
        $depots = count(array_filter($e->structures, fn (array $s) => $s['kind'] === 'depot'));
        if ($e->wave >= 1 && $e->wave <= 6 && $depots < 2 && $e->gold >= 20) {
            $this->try($e, ['type' => 'build', 'kind' => 'depot', 'hex' => $this->quiet($e, $paths)]);
        }
        for ($guard = 0; $guard < 30; $guard++) {
            $towers = array_filter($e->structures, fn (array $s) => in_array($s['kind'], self::SHOOTERS, true));
            $low = null;
            foreach ($towers as $key => $s) {
                if ($s['level'] < $e->rules()->maxLevel($s['kind']) && ($low === null || $s['level'] < $towers[$low]['level'])) {
                    $low = $key;
                }
            }
            $upgradeCost = $low === null ? PHP_INT_MAX : (int) $e->rules()->level($towers[$low]['kind'], $towers[$low]['level'] + 1)['cost'];
            if (count($towers) < 6 + $e->wave / 2 && $e->gold >= 8) {
                $hex = $this->best($e, $paths, 2);
                if ($hex === null || ! $this->try($e, ['type' => 'build', 'kind' => $this->shooter(count($towers)), 'hex' => $hex])) {
                    break;
                }
            } elseif ($low !== null && $e->gold >= $upgradeCost) {
                $this->try($e, ['type' => 'upgrade', 'hex' => (string) $low]);
            } else {
                break;
            }
        }
    }

    /**
     * The exploit, for measuring it: every tile around the Reactor Core walled with a barricade but one, so the whole enemy
     * walks through a single hole, with the Towers piled on it. Run again each wave to put back what was broken down.
     */
    private function maze(SiegeEngine $e): void
    {
        foreach (SiegeMap::core()->neighbors() as $i => $n) {
            if ($i > 0) {
                $this->try($e, ['type' => 'build_wall', 'hex' => SiegeMap::core()->key(), 'to' => $n->key()]);
            }
        }
    }

    /** @param  array<string, mixed>  $action */
    private function try(SiegeEngine $e, array $action): bool
    {
        if (array_key_exists('hex', $action) && $action['hex'] === null) {
            return false;
        }
        try {
            array_push($this->events, ...$e->act(1, $action));

            return true;
        } catch (RuleViolation) {
            return false;
        }
    }

    /**
     * The free tile that sees the most of the enemy's ways in (counting tiles near the core more).
     *
     * @param  array<int, list<string>>  $paths
     */
    private function best(SiegeEngine $e, array $paths, int $range): ?string
    {
        $walked = [];
        foreach ($paths as $path) {
            foreach ($path as $k) {
                $walked[$k] = ($walked[$k] ?? 0) + 1;
            }
        }
        $bestKey = null;
        $bestScore = 0;
        foreach ($e->map()->board->grid->cells() as $hex) {
            $k = $hex->key();
            if (isset($walked[$k]) || isset($e->structures[$k]) || $e->championHex === $k || ! $e->map()->buildable($hex)) {
                continue;
            }
            $score = 0;
            foreach ($walked as $w => $n) {
                if (Hex::fromKey($w)->distanceTo($hex) <= $range) {
                    $score += $n;
                }
            }
            if ($score > $bestScore) {
                [$bestKey, $bestScore] = [$k, $score];
            }
        }

        return $bestKey;
    }

    /** @param  array<int, list<string>>  $paths */
    private function quiet(SiegeEngine $e, array $paths): ?string
    {
        $walked = array_flip(array_merge(...array_values($paths)));
        foreach ($e->map()->board->grid->cells() as $hex) {
            if (! isset($walked[$hex->key()]) && ! isset($e->structures[$hex->key()]) && $e->championHex !== $hex->key() && $e->map()->buildable($hex) && $hex->distanceTo(SiegeMap::core()) >= 5) {
                return $hex->key();
            }
        }

        return null;
    }
}
