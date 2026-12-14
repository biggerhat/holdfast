<?php

namespace App\Game\Gauntlet\Run;

use InvalidArgumentException;

/**
 * Shop events: every few rounds, before the shop opens, the camp meets someone and the player picks one of two answers.
 * Read from `resources/game/gauntlet/events.json` and checked as it loads. A choice may give or take `gold`, `xp` and `hp`,
 * give `rerolls` (free this round), give a `unit_tier` unit (a random one of that tier still in the pool, onto the bench) or
 * `gamble` gold (`pct` chance of `win`, else `lose`).
 */
final class Events
{
    public const EFFECTS = ['gold', 'xp', 'hp', 'rerolls', 'unit_tier', 'gamble'];

    private static ?self $default = null;

    /** @param  list<array<string, mixed>>  $events */
    public function __construct(private readonly array $events)
    {
        $ids = array_column($events, 'id');
        if ($ids === [] || count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Events need unique ids.');
        }
        foreach ($events as $event) {
            if (! is_string($event['name'] ?? null) || ! is_string($event['text'] ?? null) || count($event['choices'] ?? []) < 2) {
                throw new InvalidArgumentException("Event {$event['id']} needs a name, a text and at least two choices.");
            }
            foreach ($event['choices'] as $choice) {
                if (! is_string($choice['label'] ?? null) || ! is_string($choice['text'] ?? null)) {
                    throw new InvalidArgumentException("Event {$event['id']} has a choice without a label and text.");
                }
                foreach (array_diff(array_keys($choice), ['label', 'text', ...self::EFFECTS]) as $unknown) {
                    throw new InvalidArgumentException("Event {$event['id']} has an unknown effect {$unknown}.");
                }
                foreach (['gold', 'xp', 'hp', 'rerolls', 'unit_tier'] as $key) {
                    if (isset($choice[$key]) && ! is_int($choice[$key])) {
                        throw new InvalidArgumentException("Event {$event['id']}: {$key} must be a whole number.");
                    }
                }
                if (isset($choice['unit_tier']) && ! in_array($choice['unit_tier'], [1, 2, 3, 4, 5], true)) {
                    throw new InvalidArgumentException("Event {$event['id']}: unit_tier must be 1 to 5.");
                }
                if (isset($choice['gamble']) && (! is_int($choice['gamble']['pct'] ?? null) || ! is_int($choice['gamble']['win'] ?? null) || ! is_int($choice['gamble']['lose'] ?? null) || $choice['gamble']['pct'] < 1 || $choice['gamble']['pct'] > 99)) {
                    throw new InvalidArgumentException("Event {$event['id']}: a gamble needs pct (1 to 99), win and lose.");
                }
            }
        }
    }

    public static function default(): self
    {
        $file = dirname(__DIR__, 4).'/resources/game/gauntlet/events.json';

        return self::$default ??= new self(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)['events']);
    }

    /** @return array<string, mixed> */
    public function event(string $id): array
    {
        foreach ($this->events as $event) {
            if ($event['id'] === $id) {
                return $event;
            }
        }
        throw new InvalidArgumentException("There is no event {$id}.");
    }

    /** The event of a round: every run meets them in its own order, each once before any comes back. @return array<string, mixed> */
    public function pick(int $seed, int $round): array
    {
        $order = $this->events;
        usort($order, fn (array $a, array $b) => [Rand::key($seed.'|event|'.$a['id']), $a['id']] <=> [Rand::key($seed.'|event|'.$b['id']), $b['id']]);

        return $order[intdiv($round, Rules::EVENT_EVERY) % count($order)];
    }
}
