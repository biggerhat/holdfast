<?php

namespace App\Console\Commands;

use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use Illuminate\Console\Command;
use InvalidArgumentException;

class GauntletBattle extends Command
{
    protected $signature = 'gauntlet:battle
        {--a= : Side A as comma-separated unit ids; add *2 or *3 for stars (default: the first units)}
        {--b= : Side B, the same way}
        {--walls= : Walls on tile edges, as "q,r|q,r" pairs separated by spaces}
        {--events : Also print the full event log}
        {--list : List the units and exit}';

    protected $description = 'Run one deterministic auto-battler fight and print the result as JSON';

    public function handle(): int
    {
        $registry = UnitRegistry::default();
        if ($this->option('list')) {
            foreach ($registry->units() as $u) {
                $this->line(sprintf('%-16s tier %d  %-14s %s', $u['id'], $u['tier'], $u['theme'], implode(',', $u['traits'])));
            }

            return self::SUCCESS;
        }
        $map = Arena::standard();
        try {
            foreach (array_filter(explode(' ', (string) $this->option('walls'))) as $edge) {
                [$x, $y] = array_map(Hex::fromKey(...), explode('|', $edge));
                $map->addWall($x, $y);
            }
            $ids = array_keys($registry->units());
            $a = $this->board('a', $this->option('a') ?: implode(',', array_slice($ids, 0, 4)), $registry);
            $b = $this->board('b', $this->option('b') ?: implode(',', array_slice($ids, 4, 4)), $registry);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $result = Battle::run($map, $a, $b, $registry);
        $out = $result->summary();
        if ($this->option('events')) {
            $out['events'] = $result->events;
        }
        $this->line(json_encode($out));

        return self::SUCCESS;
    }

    /** @return list<array{unit: string, hex: string, star: int}> */
    private function board(string $side, string $spec, UnitRegistry $registry): array
    {
        $zone = Arena::zone($side);
        $board = [];
        foreach (array_filter(explode(',', $spec)) as $i => $part) {
            [$unit, $star] = array_pad(explode('*', trim($part)), 2, '1');
            $registry->unit($unit);
            if (! isset($zone[$i])) {
                throw new InvalidArgumentException("Side {$side} has no room for {$part}.");
            }
            $board[] = ['unit' => $unit, 'hex' => $zone[$i]->key(), 'star' => (int) $star];
        }

        return $board;
    }
}
