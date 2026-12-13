<?php

namespace App\Game\Gauntlet\Run;

use App\Game\Gauntlet\UnitRegistry;
use InvalidArgumentException;

/**
 * Items (`resources/game/gauntlet/items.json`): gear a unit carries into a fight, one each of a weapon, an armor and an accessory.
 * An item is a `bonus` of buffs and rules for the unit that carries it.
 */
final class Items
{
    public const SLOTS = ['weapon', 'armor', 'accessory'];

    private static ?self $default = null;

    /** @param  list<array<string, mixed>>  $items */
    public function __construct(private readonly array $items)
    {
        $ids = array_column($items, 'id');
        if ($ids === [] || count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('items need unique ids.');
        }
        foreach ($items as $i) {
            if (! is_string($i['name'] ?? null) || ! is_string($i['text'] ?? null) || ! in_array($i['slot'] ?? null, self::SLOTS, true)) {
                throw new InvalidArgumentException("item {$i['id']} needs a name, text and a slot.");
            }
            if (($i['bonus'] ?? []) === []) {
                throw new InvalidArgumentException("item {$i['id']} does nothing.");
            }
            foreach ($i['bonus'] as $key => $amount) {
                if (! in_array($key, [...UnitRegistry::BUFFS, ...UnitRegistry::RULES], true) || ! is_int($amount)) {
                    throw new InvalidArgumentException("item {$i['id']}: bonus has unknown or non-whole {$key}.");
                }
            }
        }
    }

    public static function default(): self
    {
        $file = dirname(__DIR__, 4).'/resources/game/gauntlet/items.json';

        return self::$default ??= new self(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)['items']);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->items;
    }

    /** @return array<string, mixed> */
    public function find(string $id): array
    {
        foreach ($this->items as $i) {
            if ($i['id'] === $id) {
                return $i;
            }
        }
        throw new InvalidArgumentException("There is no item {$id}.");
    }

    /**
     * What a unit's items add up to.
     *
     * @param  array<string, ?string>  $worn  slot => item id
     * @return array<string, int>
     */
    public function bonusOf(array $worn): array
    {
        $total = [];
        foreach ($worn as $id) {
            foreach ($id === null ? [] : $this->find($id)['bonus'] as $key => $amount) {
                $total[$key] = ($total[$key] ?? 0) + $amount;
            }
        }

        return $total;
    }

    /** A pure function of the seed, the round and a counter: which item drops (from a boss or a knockout). */
    public function draw(int $seed, int $round, int $n): string
    {
        return $this->items[Rand::draw($seed, 600000 + $round * 100 + $n, count($this->items))]['id'];
    }
}
