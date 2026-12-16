<?php

namespace App\Game\Skirmish;

use App\Game\GameData;

/** Skirmish's numbers and board (`resources/game/skirmish.json`): read from here, never copied into a page. */
final class SkirmishRules
{
    private static ?self $default = null;

    /** @param  array<string, mixed>  $d */
    private function __construct(public readonly array $d) {}

    public static function default(): self
    {
        return self::$default ??= new self(GameData::read('skirmish'));
    }

    /** @return array{hp: int, speed: int, range: int, attack: int, ability: array<string, mixed>, passive: ?string} */
    public function champion(string $id): array
    {
        return $this->d['champions'][$id] ?? throw new \InvalidArgumentException("No Skirmish Champion {$id}.");
    }

    /** @return list<string> */
    public function championIds(): array
    {
        return array_keys($this->d['champions']);
    }

    public function teamSize(): int
    {
        return (int) $this->d['team_size'];
    }
}
