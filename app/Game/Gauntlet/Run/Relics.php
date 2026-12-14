<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\UnitRegistry;
use InvalidArgumentException;

/**
 * Relics (what a boss round pays out) and the bosses themselves, both read from `resources/game/gauntlet/`.
 *
 * A relic is a `bonus` (buffs and rules for every unit you field, like a Coach's) and/or an `enemy` block (buffs for every
 * unit you fight). A boss is a beast (`beasts.json`) headlining a normal board of its round, built by `BotBoard`, with a
 * `bonus` block on every unit.
 */
final class Relics
{
    private static ?self $default = null;

    /** What a boss may bring besides its stats: units of its own, and walls across its half. */
    public const MAX_ADDS = 3;

    public const MAX_BOSS_WALLS = 3;

    /** @param  list<array<string, mixed>>  $relics @param  list<array<string, mixed>>  $bosses */
    public function __construct(private readonly array $relics, private readonly array $bosses)
    {
        $this->check($relics, 'relic', ['bonus' => [...UnitRegistry::BUFFS, ...UnitRegistry::RULES, ...self::counts()], 'enemy' => UnitRegistry::BUFFS, 'effects' => Picks::EFFECTS]);
        $this->check($bosses, 'boss', ['bonus' => [...UnitRegistry::BUFFS, ...UnitRegistry::RULES]]);
        $registry = UnitRegistry::default();
        foreach ($bosses as $boss) {
            // a boss may bring a few more units of its own (`adds`) and put walls across its half (`walls`)
            foreach ($boss['adds'] ?? [] as $unit) {
                if (! is_string($unit) || ! isset($registry->units()[$unit])) {
                    throw new InvalidArgumentException("boss {$boss['id']} adds a unit that does not exist.");
                }
            }
            if (! is_string($boss['beast'] ?? null) || ! isset($registry->beasts()[$boss['beast']])) {
                throw new InvalidArgumentException("boss {$boss['id']} needs a beast from beasts.json.");
            }
            if (count($boss['adds'] ?? []) > self::MAX_ADDS || ! is_int($boss['walls'] ?? 0) || ($boss['walls'] ?? 0) < 0 || ($boss['walls'] ?? 0) > self::MAX_BOSS_WALLS) {
                throw new InvalidArgumentException("boss {$boss['id']} has too many adds or walls.");
            }
        }
    }

    public static function default(): self
    {
        $dir = dirname(__DIR__, 4).'/resources/game/gauntlet/';
        $read = fn (string $file, string $key) => json_decode((string) file_get_contents($dir.$file), true, flags: JSON_THROW_ON_ERROR)[$key];

        return self::$default ??= new self($read('relics.json', 'relics'), $read('bosses.json', 'bosses'));
    }

    /** @return list<array<string, mixed>> */
    public function relics(): array
    {
        return $this->relics;
    }

    /** @return array<string, mixed> */
    public function relic(string $id): array
    {
        foreach ($this->relics as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        throw new InvalidArgumentException("There is no relic {$id}.");
    }

    /** @return array<string, mixed>|null a boss by id, or null for one that no longer exists */
    public function boss(string $id): ?array
    {
        foreach ($this->bosses as $b) {
            if ($b['id'] === $id) {
                return $b;
            }
        }

        return null;
    }

    /**
     * The boss of a boss round: every run meets the bosses in its own order, each once before any comes back.
     *
     * @return array<string, mixed>
     */
    public function bossFor(int $seed, int $round): array
    {
        $order = $this->bosses;
        usort($order, fn (array $a, array $b) => [Rand::key($seed.'|'.$a['id']), $a['id']] <=> [Rand::key($seed.'|'.$b['id']), $b['id']]);

        return $order[(intdiv($round, Rules::BOSS_EVERY) - 1) % count($order)];
    }

    /**
     * Three relics to choose from, none the run already holds: a pure function of the seed and the round.
     *
     * @param  list<string>  $owned
     * @return list<string>
     */
    public function offer(int $seed, int $round, array $owned): array
    {
        return $this->draw($seed, 900000 + $round * 10, $owned, false);
    }

    /**
     * Three augments to choose from, none the run already holds: a pure function of the seed and the round.
     *
     * @param  list<string>  $owned
     * @return list<string>
     */
    public function augmentOffer(int $seed, int $round, array $owned): array
    {
        return $this->draw($seed, 700000 + $round * 10, $owned, true);
    }

    /**
     * @param  list<string>  $owned
     * @return list<string>
     */
    private function draw(int $seed, int $key, array $owned, bool $augments): array
    {
        $pool = array_values(array_filter(array_column(array_filter($this->relics, fn (array $r) => ($r['augment'] ?? false) === $augments), 'id'), fn (string $id) => ! in_array($id, $owned, true)));
        $offer = [];
        for ($i = 0; $i < Rules::RELIC_CHOICES && $pool !== []; $i++) {
            $at = Rand::draw($seed, $key + $i, count($pool));
            $offer[] = $pool[$at];
            array_splice($pool, $at, 1);
        }

        return $offer;
    }

    /** @return list<string> */
    private static function counts(): array
    {
        return array_map(fn (string $id) => UnitRegistry::COUNTS.$id, array_keys(UnitRegistry::default()->traits()));
    }

    /**
     * @param  list<array<string, mixed>>  $list
     * @param  array<string, list<string>>  $blocks  block name => the keys it may hold
     */
    private function check(array $list, string $what, array $blocks): void
    {
        $ids = array_column($list, 'id');
        if ($ids === [] || count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException("{$what}s need unique ids.");
        }
        foreach ($list as $item) {
            if (! is_string($item['name'] ?? null) || ! is_string($item['text'] ?? null)) {
                throw new InvalidArgumentException("{$what} {$item['id']} needs a name and text.");
            }
            foreach ($blocks as $block => $allowed) {
                foreach ($item[$block] ?? [] as $key => $amount) {
                    if (! in_array($key, $allowed, true) || ! is_int($amount)) {
                        throw new InvalidArgumentException("{$what} {$item['id']}: {$block} has unknown or non-whole {$key}.");
                    }
                }
            }
            if (($item['bonus'] ?? []) === [] && ($item['enemy'] ?? []) === [] && ($item['effects'] ?? []) === []) {
                throw new InvalidArgumentException("{$what} {$item['id']} does nothing.");
            }
        }
    }
}
