<?php

namespace App\Game\Gauntlet\Battle;

/** How a fight ended, and the log the client replays. */
final class BattleResult
{
    /**
     * @param  'a'|'b'|'draw'  $winner
     * @param  list<array{id: int, unit: string, star: int, hp: int}>  $survivors  of the winning side (empty for a draw)
     * @param  list<array<string, mixed>>  $events
     */
    public function __construct(
        public readonly string $winner,
        public readonly int $ticks,
        public readonly array $survivors,
        public readonly array $events,
    ) {}

    /** @return array{winner: string, ticks: int, survivors: list<array{id: int, unit: string, star: int, hp: int}>} */
    public function summary(): array
    {
        return ['winner' => $this->winner, 'ticks' => $this->ticks, 'survivors' => $this->survivors];
    }
}
