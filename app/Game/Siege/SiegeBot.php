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

    /**
     * @param  string  $level  'normal', 'maze', 'none', 'mix' (every kind of shooter in turn) or 'only-<kind>' (just that shooter)
     * @param  int  $seat  which defender it plays (1 alone; any seat of a co-op siege or a Lapse)
     */
    public function __construct(public readonly string $level = 'normal', public readonly int $seat = 1) {}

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
        $engine->actAs($this->seat);
        if ($engine->offer !== null) {
            array_push($this->events, ...$engine->act($this->seat, ['type' => 'pick_boon', 'boon' => $engine->offer[0]]));
            $engine->actAs($this->seat);
            if ($engine->offer !== null) {
                return true;   // the table has not settled it yet: the others vote too
            }
        }
        $this->spend($engine);
        if (! $engine->armed && $engine->abilityCd === 0 && $engine->championHex !== null && $this->level !== 'none') {
            array_push($this->events, ...$engine->act($this->seat, ['type' => 'arm_ability']));
            $engine->actAs($this->seat);
        }
        array_push($this->events, ...$engine->act($this->seat, ['type' => 'start_wave']));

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
        // mend what the last wave wore down, before anything new
        if ($e->wear !== []) {
            $this->try($e, ['type' => 'repair_all']);
        }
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
        if (in_array($this->level, ['funnel', 'enclosed', 'thick-funnel'], true)) {
            $this->enclose($e, $this->level === 'enclosed' ? null : 0);
        }
        if ($this->level === 'spread') {
            $this->spread($e);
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

    /**
     * The layouts the balance sim compares: a barricade on every side of the Reactor Core (`$open` null: all six, a full enclosure), or on all
     * but one (`$open` the index of the side left open: the funnel, with the Towers piled on its aisle). Worn walls are mended and, with the gold,
     * made stronger; what was broken is put back.
     */
    private function enclose(SiegeEngine $e, ?int $open): void
    {
        foreach (SiegeMap::core()->neighbors() as $i => $n) {
            if ($i !== $open) {
                $this->try($e, ['type' => 'build_wall', 'hex' => SiegeMap::core()->key(), 'to' => $n->key()]);
            }
        }
        if ($this->level === 'thick-funnel' || $this->level === 'enclosed') {
            foreach (array_keys($e->barricades) as $edge) {
                [$a, $b] = explode('|', $edge);
                if (($e->barricades[$edge]['level'] ?? 1) < 2 && $e->gold >= 40) {
                    $this->try($e, ['type' => 'upgrade_wall', 'hex' => $a, 'to' => $b]);
                }
            }
        }
    }

    /** No walls at all, the Towers spread round the core evenly instead of piled on the enemy's way. */
    private function spread(SiegeEngine $e): void
    {
        $ring = array_values(array_filter(iterator_to_array($e->map()->board->grid->cells(), false), fn (Hex $h) => $h->distanceTo(SiegeMap::core()) === 3));
        $built = count(array_filter($e->structures, fn (array $s) => in_array($s['kind'], self::SHOOTERS, true)));
        foreach ($ring as $i => $hex) {
            if ($built >= 6 + intdiv($e->wave, 2) || $e->gold < 8) {
                break;
            }
            if (($i % 2 === 0 || $e->wave > 4) && $e->isFree($hex) && ! isset($e->structures[$hex->key()]) && $this->try($e, ['type' => 'build', 'kind' => 'tower', 'hex' => $hex->key()])) {
                $built++;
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
            array_push($this->events, ...$e->act($this->seat, $action));

            return true;
        } catch (RuleViolation) {
            return false;
        } finally {
            $e->actAs($this->seat);   // an action puts the live numbers back to the host's: the bot reads its own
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
            if (isset($walked[$k]) || isset($e->structures[$k]) || $e->championHex === $k || ! $e->isFree($hex)) {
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
            if (! isset($walked[$hex->key()]) && ! isset($e->structures[$hex->key()]) && $e->championHex !== $hex->key() && $e->isFree($hex) && $hex->distanceTo(SiegeMap::core()) >= 5) {
                return $hex->key();
            }
        }

        return null;
    }
}
