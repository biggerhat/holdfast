<?php

namespace App\Console\Commands;

use App\Game\Hex\Hex;
use App\Game\Live\LiveRoom;
use Illuminate\Console\Command;

class LiveSimulate extends Command
{
    protected $signature = 'live:simulate {--rooms=50 : rooms stepped together} {--seconds=20 : game seconds to play} {--seed=1}';

    protected $description = 'Play bot rooms with no network, and measure what one tick costs (the budget is 100 ms) for all of them together.';

    public function handle(): int
    {
        $rooms = max(1, (int) $this->option('rooms'));
        $ticks = max(1, (int) $this->option('seconds')) * (1000 / LiveRoom::TICK_MS);
        mt_srand((int) $this->option('seed'));
        $all = [];
        for ($i = 0; $i < $rooms; $i++) {
            $room = new LiveRoom;
            for ($seat = 1; $seat <= LiveRoom::MAX_SEATS; $seat++) {
                $room->join("bot-{$i}-{$seat}", "Bot {$seat}");
            }
            $all[] = $room;
        }
        $took = [];
        $bytes = 0;
        $finished = 0;
        $length = [];
        for ($t = 0; $t < $ticks; $t++) {
            $started = hrtime(true);
            foreach ($all as $i => $room) {
                $this->think($room, $i);
                $room->step();
                // what the server does next: one snapshot, encoded once, sent to each of the four players
                $bytes += strlen(json_encode(['t' => 'state', ...$room->snapshot()])) * LiveRoom::MAX_SEATS;
                if ($room->winner !== null) {
                    $finished++;
                    $length[] = $room->tick;
                    $all[$i] = $room = new LiveRoom;
                    for ($seat = 1; $seat <= LiveRoom::MAX_SEATS; $seat++) {
                        $room->join("bot-{$i}-{$seat}", "Bot {$seat}");
                    }
                }
            }
            $took[] = (hrtime(true) - $started) / 1e6;
        }
        sort($took);
        $n = count($took);
        $avg = array_sum($took) / $n;
        $p99 = $took[(int) floor(($n - 1) * 0.99)];
        $this->table(['rooms', 'players', 'ticks', 'avg ms/tick', 'p99', 'max', 'budget', 'KB/s out', 'matches done', 'median match'], [[
            $rooms, $rooms * LiveRoom::MAX_SEATS, $n, round($avg, 2), round($p99, 2), round(max($took), 2), LiveRoom::TICK_MS,
            round($bytes / 1024 / ($n * LiveRoom::TICK_MS / 1000)), $finished, $length ? sprintf('%.0fs', $this->median($length) * LiveRoom::TICK_MS / 1000) : '-',
        ]]);
        $this->line(sprintf('One core could carry about %d rooms (%d players) at half the tick budget, before sockets.', $rooms * (LiveRoom::TICK_MS / 2) / max($avg, 0.001), 4 * $rooms * (LiveRoom::TICK_MS / 2) / max($avg, 0.001)));

        return self::SUCCESS;
    }

    /** a bot: attack the nearest living player in reach, else walk to them (and sometimes wander) */
    private function think(LiveRoom $room, int $offset): void
    {
        // each room's bots decide on their own tick (people do not all click on the same one)
        if (($room->tick + $offset) % 4 !== 0) {
            return;
        }
        $snap = $room->snapshot()['players'];
        foreach ($snap as $seat => $p) {
            if ($p['down']) {
                continue;
            }
            $from = Hex::fromKey($p['hex']);
            $best = null;
            $bestD = PHP_INT_MAX;
            foreach ($snap as $other => $q) {
                if ($other === $seat || $q['down']) {
                    continue;
                }
                $d = $from->distanceTo(Hex::fromKey($q['hex']));
                if ($d < $bestD) {
                    [$best, $bestD] = [$other, $d];
                }
            }
            if ($best === null) {
                continue;
            }
            if ($bestD <= LiveRoom::RANGE) {
                $room->intent($seat, ['t' => 'attack', 'target' => $best]);
            } else {
                $room->intent($seat, ['t' => 'move', 'to' => $snap[$best]['hex']]);
            }
        }
    }

    /** @param list<int> $xs */
    private function median(array $xs): float
    {
        sort($xs);

        return $xs[intdiv(count($xs), 2)];
    }
}
