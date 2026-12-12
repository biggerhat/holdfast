<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\UnitRegistry;
use InvalidArgumentException;

/**
 * Run modifiers (`resources/game/gauntlet/modifiers.json`): one rule that holds for the whole table all run, drawn from the run's seed.
 * It has `effects` (like a Coach's) and/or a `bonus` block of buffs and rules for every unit that fights, on either side.
 */
final class Modifiers
{
    private static ?self $default = null;

    /** @param  list<array<string, mixed>>  $modifiers */
    public function __construct(private readonly array $modifiers)
    {
        $ids = array_column($modifiers, 'id');
        if ($ids === [] || count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('modifiers need unique ids.');
        }
        foreach ($modifiers as $m) {
            if (! is_string($m['name'] ?? null) || ! is_string($m['text'] ?? null)) {
                throw new InvalidArgumentException("modifier {$m['id']} needs a name and text.");
            }
            foreach (['effects' => Picks::EFFECTS, 'bonus' => [...UnitRegistry::BUFFS, ...UnitRegistry::RULES]] as $block => $allowed) {
                foreach ($m[$block] ?? [] as $key => $amount) {
                    if (! in_array($key, $allowed, true) || ! is_int($amount)) {
                        throw new InvalidArgumentException("modifier {$m['id']}: {$block} has unknown or non-whole {$key}.");
                    }
                }
            }
            if (($m['effects'] ?? []) === [] && ($m['bonus'] ?? []) === []) {
                throw new InvalidArgumentException("modifier {$m['id']} does nothing.");
            }
        }
    }

    public static function default(): self
    {
        $file = dirname(__DIR__, 4).'/resources/game/gauntlet/modifiers.json';

        return self::$default ??= new self(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)['modifiers']);
    }

    /** @return array<string, mixed> */
    public function find(string $id): array
    {
        foreach ($this->modifiers as $m) {
            if ($m['id'] === $id) {
                return $m;
            }
        }
        throw new InvalidArgumentException("There is no modifier {$id}.");
    }

    /** The modifier a run's seed draws. */
    public function idFor(int $seed): string
    {
        return $this->modifiers[Rand::draw($seed, 800001, count($this->modifiers))]['id'];
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->modifiers;
    }
}
