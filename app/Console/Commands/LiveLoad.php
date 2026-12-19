<?php

namespace App\Console\Commands;

use App\Game\Hex\Hex;
use App\Game\Live\LiveRoom;
use App\Game\Live\LiveToken;
use Illuminate\Console\Command;
use Ratchet\RFC6455\Messaging\CloseFrameChecker;
use Ratchet\RFC6455\Messaging\Frame;
use Ratchet\RFC6455\Messaging\MessageBuffer;
use React\EventLoop\Loop;
use React\Socket\ConnectionInterface;
use React\Socket\Connector;

class LiveLoad extends Command
{
    protected $signature = 'live:load {--rooms=20 : rooms of four bots} {--seconds=30} {--address=127.0.0.1:8090} {--prefix=load}';

    protected $description = 'Load-test a running live:serve over real websockets: bots in every seat, round trip and the server\'s own tick time.';

    /** @var list<float> round trips in ms */
    private array $rtts = [];

    private int $messages = 0;

    private int $connected = 0;

    private int $failed = 0;

    /** @var array<string, mixed> */
    private array $serverStats = [];

    public function handle(): int
    {
        $rooms = max(1, (int) $this->option('rooms'));
        $loop = Loop::get();
        $connector = new Connector([], $loop);
        $key = (string) config('app.key');
        $address = (string) $this->option('address');
        $stats = null;
        for ($room = 0; $room < $rooms; $room++) {
            for ($seat = 1; $seat <= LiveRoom::MAX_SEATS; $seat++) {
                $token = LiveToken::issue($key, "{$this->option('prefix')}-{$room}", "sid-{$room}-{$seat}", "Bot {$seat}", 600);
                $connector->connect($address)->then(
                    function (ConnectionInterface $c) use ($address, $token, &$stats, $room, $seat): void {
                        $this->bot($c, $address, $token);
                        if ($room === 0 && $seat === 1) {
                            $stats = $c;
                        }
                    },
                    function (): void {
                        $this->failed++;
                    },
                );
            }
        }
        // ask the server how long its ticks took, once the run is nearly over
        $loop->addTimer(max(1, (int) $this->option('seconds') - 1), function () use (&$stats): void {
            $stats?->write($this->frame(['t' => 'stats']));
        });
        $loop->addTimer((int) $this->option('seconds'), fn () => $loop->stop());
        $loop->run();

        sort($this->rtts);
        $n = count($this->rtts);
        $this->table(['bots', 'connected', 'failed', 'msgs/s in', 'rtt avg ms', 'rtt p99', 'rtt max'], [[
            $rooms * 4, $this->connected, $this->failed, round($this->messages / max(1, (int) $this->option('seconds'))),
            $n ? round(array_sum($this->rtts) / $n, 1) : '-', $n ? round($this->rtts[(int) floor(($n - 1) * 0.99)], 1) : '-', $n ? round(max($this->rtts), 1) : '-',
        ]]);
        $this->line('Server: '.json_encode($this->serverStats));

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $msg */
    private function frame(array $msg): string
    {
        return (new Frame(json_encode($msg), true, Frame::OP_TEXT))->maskPayload()->getContents();
    }

    private function bot(ConnectionInterface $c, string $address, string $token): void
    {
        $seat = 0;
        $buffer = new MessageBuffer(new CloseFrameChecker, function ($m) use ($c, &$seat): void {
            $this->messages++;
            $msg = json_decode($m->getPayload(), true);
            match ($msg['t'] ?? null) {
                'welcome' => $seat = $msg['seat'],
                'pong' => $this->rtts[] = max(0.0, (int) (microtime(true) * 1000) - $msg['c']),
                'stats' => $this->serverStats = array_diff_key($msg, ['t' => 1]),
                'state' => $this->think($c, $seat, $msg),
                default => null,
            };
        }, null, false, null, null, null, fn (string $d) => $c->write($d));
        // the handshake is one plain HTTP request, and its answer ends at a blank line; everything after that is websocket frames
        $head = '';
        $c->on('data', function (string $data) use ($c, &$head, $buffer, $token): void {
            if ($head === null) {
                $buffer->onData($data);

                return;
            }
            $head .= $data;
            if (! str_contains($head, "\r\n\r\n")) {
                return;
            }
            [$status, $rest] = explode("\r\n\r\n", $head, 2);
            $head = null;
            if (! str_contains($status, ' 101 ')) {
                $this->failed++;
                $c->close();

                return;
            }
            $this->connected++;
            $c->write($this->frame(['t' => 'hello', 'token' => $token]));
            if ($rest !== '') {
                $buffer->onData($rest);
            }
        });
        $c->write("GET / HTTP/1.1\r\nHost: {$address}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nSec-WebSocket-Version: 13\r\n\r\n");
        Loop::get()->addPeriodicTimer(2, fn () => $c->write($this->frame(['t' => 'ping', 'c' => (int) (microtime(true) * 1000)])));
    }

    /** @param array<string, mixed> $msg */
    private function think(ConnectionInterface $c, int $seat, array $msg): void
    {
        if (($msg['tick'] + $seat) % 4 !== 0 || ! isset($msg['players'][$seat]) || $msg['players'][$seat]['down']) {
            return;
        }
        $from = Hex::fromKey($msg['players'][$seat]['hex']);
        $best = null;
        $bestD = PHP_INT_MAX;
        foreach ($msg['players'] as $other => $q) {
            if ((int) $other === $seat || $q['down']) {
                continue;
            }
            $d = $from->distanceTo(Hex::fromKey($q['hex']));
            if ($d < $bestD) {
                [$best, $bestD] = [(int) $other, $d];
            }
        }
        if ($best === null) {
            return;
        }
        $c->write($this->frame($bestD <= LiveRoom::RANGE ? ['t' => 'attack', 'target' => $best] : ['t' => 'move', 'to' => $msg['players'][$best]['hex']]));
    }
}
