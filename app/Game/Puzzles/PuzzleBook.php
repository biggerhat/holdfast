<?php

namespace App\Game\Puzzles;

use App\Game\Gauntlet\Run\Rand;

/** Every Holdfast puzzle (`resources/game/puzzles.json`), in the order they are shown: easiest first. */
final class PuzzleBook
{
    private static ?self $default = null;

    /** @param  list<Puzzle>  $puzzles */
    private function __construct(private readonly array $puzzles) {}

    public static function default(): self
    {
        return self::$default ??= new self(array_map(fn (array $d) => new Puzzle($d), json_decode((string) file_get_contents(resource_path('game/puzzles.json')), true, flags: JSON_THROW_ON_ERROR)));
    }

    /** @return list<Puzzle> */
    public function all(): array
    {
        return $this->puzzles;
    }

    public function find(string $id): ?Puzzle
    {
        foreach ($this->puzzles as $p) {
            if ($p->id() === $id) {
                return $p;
            }
        }

        return null;
    }

    /** The puzzle after this one, or null for the last. */
    public function next(string $id): ?Puzzle
    {
        $ids = array_map(fn (Puzzle $p) => $p->id(), $this->puzzles);
        $i = array_search($id, $ids, true);

        return $i === false ? null : $this->puzzles[$i + 1] ?? null;
    }

    /** The day's puzzle (a UTC date, `Y-m-d`): every puzzle in turn, in an order shuffled once. */
    public function daily(string $date): Puzzle
    {
        $order = $this->puzzles;
        usort($order, fn (Puzzle $a, Puzzle $b) => strcmp(Rand::key('puzzle|'.$a->id()), Rand::key('puzzle|'.$b->id())));
        $day = intdiv((int) strtotime($date.' UTC'), 86400);

        return $order[$day % count($order)];
    }
}
