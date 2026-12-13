<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\UnitRegistry;
use InvalidArgumentException;

/**
 * The three choices a run starts with (see docs/AUTOBATTLER.md): a Commander (a theme and a buff for the board), a Coach
 * (decisions) and a Sponsor (economy). Each is a handful of named whole-number effects the run engine reads.
 */
final class Picks
{
    private static ?self $shared = null;

    /** Effects a Coach or Sponsor may carry. */
    public const EFFECTS = ['free_reroll', 'reroll_discount', 'xp_round', 'scout', 'extra_slot', 'income', 'tier_discount', 'max_interest', 'win_bonus', 'start_gold', 'streak_bonus', 'enemy_weaken', 'bench_cut', 'boss_weaken', 'discount_from', 'fusion', 'salvage', 'underdog_hp'];

    /** @param array{commanders: list<array<string, mixed>>, coaches: list<array<string, mixed>>, sponsors: list<array<string, mixed>>} $data */
    public function __construct(private readonly array $data, ?UnitRegistry $units = null)
    {
        $themes = $units ? array_unique(array_column($units->units(), 'theme')) : null;
        foreach (['commanders', 'coaches', 'sponsors'] as $kind) {
            $ids = array_column($data[$kind] ?? [], 'id');
            if ($ids === [] || count($ids) !== count(array_unique($ids))) {
                throw new InvalidArgumentException("picks.json: {$kind} needs unique ids.");
            }
        }
        foreach ($data['commanders'] as $c) {
            if ($themes !== null && ! in_array($c['id'], $themes, true)) {
                throw new InvalidArgumentException("picks.json: Commander {$c['id']} has no units of its theme.");
            }
            foreach ([...array_keys($c['theme']), ...array_keys($c['all'])] as $key) {
                if (! in_array($key, [...UnitRegistry::BUFFS, ...UnitRegistry::RULES], true)) {
                    throw new InvalidArgumentException("picks.json: {$c['id']} buffs unknown {$key}.");
                }
            }
        }
        foreach ([...$data['coaches'], ...$data['sponsors']] as $p) {
            foreach (array_keys($p['effects']) as $key) {
                if (! in_array($key, self::EFFECTS, true)) {
                    throw new InvalidArgumentException("picks.json: {$p['id']} has unknown effect {$key}.");
                }
            }
            // `bonus`: buffs and rules for every unit of yours in a fight; `enemy`: buffs (usually negative) and a few rules for every unit you fight
            foreach (['bonus' => [...UnitRegistry::BUFFS, ...UnitRegistry::RULES], 'enemy' => [...UnitRegistry::BUFFS, ...UnitRegistry::ENEMY_RULES]] as $block => $allowed) {
                foreach ($p[$block] ?? [] as $key => $amount) {
                    if (! in_array($key, $allowed, true) || ! is_int($amount)) {
                        throw new InvalidArgumentException("picks.json: {$p['id']} {$block} has unknown or non-whole {$key}.");
                    }
                }
            }
        }
    }

    public static function default(?UnitRegistry $units = null): self
    {
        if ($units === null) {
            return self::$shared ??= self::read(UnitRegistry::default());
        }

        return self::read($units);
    }

    private static function read(UnitRegistry $units): self
    {
        $data = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/resources/game/gauntlet/picks.json'), true, flags: JSON_THROW_ON_ERROR);

        return new self($data, $units);
    }

    /** @return list<array<string, mixed>> */
    public function all(string $kind): array
    {
        return $this->data[$kind];
    }

    /** @return list<string> */
    public function ids(string $kind): array
    {
        return array_column($this->data[$kind], 'id');
    }

    /** @return array<string, mixed> */
    public function find(string $kind, string $id): array
    {
        foreach ($this->data[$kind] as $pick) {
            if ($pick['id'] === $id) {
                return $pick;
            }
        }
        throw new RuleViolation("There is no {$id} to choose.");
    }
}
