<?php

namespace App\Game\Gauntlet\Run;

/** Where a run gets the boards it fights, when they are not made up: the saved boards of other runs. */
interface OpponentSource
{
    /**
     * A board for this round, on side B of the arena, close in power to the one given, or null when there is none.
     * It must never be a board from the run with this seed. Boards of players with a rating near `$rating` come first.
     *
     * @return ?array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>}
     */
    public function ghost(int $round, int $power, int $seed, ?int $rating = null): ?array;

    /**
     * Up to $count other runs to keep as rivals for a whole run, chosen by the seed and never the run with this seed.
     * A rival is named by the run it comes from: `rival` gives its board for any round. Runs of players with a rating near `$rating` come first.
     *
     * @return list<array{game: int, name: string, commander: ?string}>
     */
    public function rivals(int $count, int $seed, ?int $rating = null): array;

    /**
     * The board that run had in this round, on side B, or null when it never got that far.
     *
     * @return ?array{label: string, units: list<array{unit: string, hex: string, star: int}>, walls: list<string>, ghost: int}
     */
    public function rival(int $game, int $round): ?array;
}
