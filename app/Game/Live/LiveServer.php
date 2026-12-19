<?php

namespace App\Game\Live;

use App\Game\Delve\Delve;
use Closure;
use GuzzleHttp\Psr7\Message;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Ratchet\RFC6455\Handshake\RequestVerifier;
use Ratchet\RFC6455\Handshake\ServerNegotiator;
use Ratchet\RFC6455\Messaging\CloseFrameChecker;
use Ratchet\RFC6455\Messaging\Frame;
use Ratchet\RFC6455\Messaging\MessageBuffer;
use React\EventLoop\LoopInterface;
use React\Socket\ConnectionInterface;
use React\Socket\SocketServer;
use SplObjectStorage;
use Throwable;

/**
 * The spike's game server: a websocket server on a ReactPHP loop that holds the rooms in memory and steps them on a fixed clock.
 *
 * A connection says hello with a token the web app signed (`LiveToken`), is seated in that token's room, and from then on sends
 * intents and receives a snapshot every tick. Nothing here trusts a client: sizes, rates and shapes are checked before the room sees them.
 */
final class LiveServer
{
    /** longest message a client may send */
    private const MAX_BYTES = 2048;

    /** intents a connection may send each second */
    private const MAX_PER_SECOND = 30;

    /** an empty room is dropped after this many seconds */
    private const EMPTY_ROOM_SECONDS = 60;

    /** @var array<string, LiveSim> keyed `game:code` */
    private array $rooms = [];

    /** @var array<string, int> the layout version each room's players last got */
    private array $layouts = [];

    /** @var array<string, float> room code => when it became empty */
    private array $emptySince = [];

    /** @var SplObjectStorage<ConnectionInterface, array{buffer: ?string, ws: bool, room: ?string, seat: ?int, sent: int, window: float}> */
    private SplObjectStorage $conns;

    private ServerNegotiator $negotiator;

    /** Called every few seconds with `stats()`, so a monitor in another process (the admin page) can see this one. */
    public ?Closure $publish = null;

    private float $last;

    private float $owed = 0.0;

    /** @var list<float> microseconds each tick took, newest last */
    private array $took = [];

    private int $bytesSent = 0;

    private SocketServer $socket;

    /** @param Closure(string): void $log */
    public function __construct(private LoopInterface $loop, private string $key, private Closure $log, private ?Closure $clock = null)
    {
        $this->conns = new SplObjectStorage;
        $this->negotiator = new ServerNegotiator(new RequestVerifier, new class implements ResponseFactoryInterface
        {
            public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
            {
                // the negotiator sets a numeric header that Guzzle 3 will not take as it is
                return new class($code, [], null, '1.1', $reasonPhrase) extends Response
                {
                    public function withHeader($header, $value): MessageInterface
                    {
                        return parent::withHeader($header, is_array($value) ? $value : (string) $value);
                    }
                };
            }
        });
        $this->last = $this->now();
    }

    public function listen(string $uri): void
    {
        $this->socket = new SocketServer($uri, [], $this->loop);
        $this->socket->on('connection', fn (ConnectionInterface $c) => $this->accept($c));
        // a fine timer, and a fixed step inside it: a late timer catches up instead of slowing the game down
        $this->loop->addPeriodicTimer(0.02, fn () => $this->pump());
        $this->loop->addPeriodicTimer(10, fn () => ($this->log)($this->report()));
        $this->loop->addPeriodicTimer(5, function (): void {
            if ($this->publish !== null) {
                try {
                    ($this->publish)($this->stats());
                } catch (Throwable) {
                    // monitoring must never take the game down
                }
            }
        });
    }

    public function close(): void
    {
        $this->socket->close();
    }

    /** A room by its key (`game:code`), made on first use. */
    public function room(string $key): LiveSim
    {
        unset($this->emptySince[$key]);

        return $this->rooms[$key] ??= str_starts_with($key, 'delve:') ? new Delve(crc32($key)) : new LiveRoom;
    }

    /** @return array<string, int|float> */
    public function stats(): array
    {
        $t = $this->took;
        sort($t);
        $n = count($t);

        return [
            'rooms' => count($this->rooms), 'connections' => count($this->conns),
            'arena_rooms' => count(array_filter(array_keys($this->rooms), fn (string $k) => str_starts_with($k, 'arena:'))),
            'delve_rooms' => count(array_filter(array_keys($this->rooms), fn (string $k) => str_starts_with($k, 'delve:'))),
            'tick_avg_ms' => $n ? round(array_sum($t) / $n / 1000, 2) : 0, 'tick_p99_ms' => $n ? round($t[(int) floor(($n - 1) * 0.99)] / 1000, 2) : 0,
            'tick_max_ms' => $n ? round(max($t) / 1000, 2) : 0, 'budget_ms' => LiveRoom::TICK_MS, 'kb_sent' => (int) ($this->bytesSent / 1024),
        ];
    }

    private function report(): string
    {
        $s = $this->stats();
        $this->took = [];
        $this->bytesSent = 0;

        return sprintf('rooms %d · connections %d · tick avg %s ms, p99 %s ms, max %s ms of %d · %d kB sent', $s['rooms'], $s['connections'], $s['tick_avg_ms'], $s['tick_p99_ms'], $s['tick_max_ms'], $s['budget_ms'], $s['kb_sent']);
    }

    private function now(): float
    {
        return $this->clock ? ($this->clock)() : microtime(true);
    }

    /** Run as many whole ticks as the clock owes (never more than a few: a stall must not become a burst). */
    public function pump(): void
    {
        $now = $this->now();
        $this->owed += $now - $this->last;
        $this->last = $now;
        $tick = LiveRoom::TICK_MS / 1000;
        $steps = 0;
        while ($this->owed >= $tick && $steps < 3) {
            $this->owed -= $tick;
            $steps++;
            $this->tick();
        }
        if ($steps === 3) {
            $this->owed = 0.0;
        }
    }

    private function tick(): void
    {
        $started = hrtime(true);
        foreach ($this->rooms as $code => $room) {
            $room->step();
            // only when something changed, and a heartbeat now and then so a client can keep its clock
            if ($room->changed() || $room->tickNumber() % 5 === 0) {
                $this->broadcast($code, $room);
            }
            if ($this->occupants($code) === 0 && $room->isEmpty()) {
                $this->emptySince[$code] ??= $this->now();
                if ($this->now() - $this->emptySince[$code] > self::EMPTY_ROOM_SECONDS) {
                    unset($this->rooms[$code], $this->emptySince[$code], $this->layouts[$code]);
                }
            }
        }
        $this->took[] = (hrtime(true) - $started) / 1000;
        if (count($this->took) > 600) {
            array_shift($this->took);
        }
    }

    private function occupants(string $code): int
    {
        $n = 0;
        foreach ($this->conns as $c) {
            $n += $this->conns[$c]['room'] === $code ? 1 : 0;
        }

        return $n;
    }

    /** One snapshot, encoded and framed once for the room, then written as it is to everyone in it. */
    private function broadcast(string $code, LiveSim $room): void
    {
        // a new floor: everyone in the room gets its map before the state that stands on it
        if (($this->layouts[$code] ?? 1) !== $room->layoutVersion()) {
            $this->layouts[$code] = $room->layoutVersion();
            $layout = (new Frame(json_encode(['t' => 'layout', 'layout' => $room->layout()], JSON_THROW_ON_ERROR)))->getContents();
            foreach ($this->conns as $c) {
                if ($this->conns[$c]['room'] === $code && $this->conns[$c]['ws']) {
                    $c->write($layout);
                }
            }
        }
        $frame = null;
        foreach ($this->conns as $c) {
            if ($this->conns[$c]['room'] === $code && $this->conns[$c]['ws']) {
                $frame ??= (new Frame(json_encode(['t' => 'state', ...$room->snapshot()], JSON_THROW_ON_ERROR)))->getContents();
                $this->bytesSent += strlen($frame);
                $c->write($frame);
            }
        }
    }

    private function send(ConnectionInterface $c, string $json): void
    {
        $frame = (new Frame($json))->getContents();
        $this->bytesSent += strlen($frame);
        $c->write($frame);
    }

    private function accept(ConnectionInterface $c): void
    {
        $this->conns[$c] = ['buffer' => '', 'ws' => false, 'room' => null, 'seat' => null, 'sent' => 0, 'window' => $this->now()];
        $c->on('data', function (string $data) use ($c): void {
            try {
                $this->handshake($c, $data);
            } catch (Throwable $e) {
                ($this->log)('handshake failed: '.$e->getMessage());
                $c->close();
            }
        });
        $c->on('close', function () use ($c): void {
            $state = $this->conns[$c];
            if ($state['room'] !== null && $state['seat'] !== null) {
                if (isset($this->rooms[$state['room']])) {
                    $this->rooms[$state['room']]->disconnect($state['seat']);
                }
            }
            $this->conns->detach($c);
        });
    }

    private function handshake(ConnectionInterface $c, string $data): void
    {
        $state = $this->conns[$c];
        $state['buffer'] .= $data;
        if (strlen($state['buffer']) > 8192) {
            $c->close();

            return;
        }
        if (! str_contains($state['buffer'], "\r\n\r\n")) {
            $this->conns[$c] = $state;

            return;
        }
        $response = $this->negotiator->handshake(Message::parseRequest($state['buffer']));
        $c->write(Message::toString($response));
        if ($response->getStatusCode() !== 101) {
            $c->close();

            return;
        }
        $state['ws'] = true;
        $state['buffer'] = null;
        $this->conns[$c] = $state;
        $c->removeAllListeners('data');
        $buffer = new MessageBuffer(
            new CloseFrameChecker,
            fn ($message) => $this->message($c, $message->getPayload()),
            function ($frame) use ($c): void {
                match ($frame->getOpcode()) {
                    Frame::OP_PING => $c->write((new Frame($frame->getPayload(), true, Frame::OP_PONG))->getContents()),
                    Frame::OP_CLOSE => $c->end((new Frame($frame->getPayload(), true, Frame::OP_CLOSE))->getContents()),
                    default => null,
                };
            },
            true,
            null,
            self::MAX_BYTES,
            self::MAX_BYTES,
            fn (string $d) => $c->write($d),
        );
        $c->on('data', [$buffer, 'onData']);
    }

    private function message(ConnectionInterface $c, string $payload): void
    {
        $state = $this->conns[$c];
        $now = $this->now();
        if ($now - $state['window'] >= 1.0) {
            $state['window'] = $now;
            $state['sent'] = 0;
        }
        if (++$state['sent'] > self::MAX_PER_SECOND) {
            $this->conns[$c] = $state;

            return;   // over the rate: dropped, not answered
        }
        $this->conns[$c] = $state;
        $msg = json_decode($payload, true);
        if (! is_array($msg)) {
            return;
        }
        if ($state['room'] === null) {
            $this->hello($c, $msg);

            return;
        }
        if (($msg['t'] ?? null) === 'stats') {
            $this->send($c, json_encode(['t' => 'stats', ...$this->stats()]));

            return;
        }
        if (($msg['t'] ?? null) === 'ping') {
            $this->send($c, json_encode(['t' => 'pong', 'c' => is_int($msg['c'] ?? null) ? $msg['c'] : 0]));

            return;
        }
        if (isset($this->rooms[$state['room']])) {
            $this->rooms[$state['room']]->intent($state['seat'], $msg);
        }
    }

    /** @param array<string, mixed> $msg */
    private function hello(ConnectionInterface $c, array $msg): void
    {
        $claim = ($msg['t'] ?? null) === 'hello' && is_string($msg['token'] ?? null) ? LiveToken::verify($this->key, $msg['token']) : null;
        if ($claim === null) {
            $this->send($c, json_encode(['t' => 'error', 'text' => 'That link has expired: join again.']));
            $c->end();

            return;
        }
        $key = $claim['game'].':'.$claim['room'];
        $room = $this->room($key);
        $seat = $room->join($claim['sid'], $claim['name'], $claim['opts']);
        if ($seat === null) {
            $this->send($c, json_encode(['t' => 'error', 'text' => 'The room is full, or its game is over.']));
            $c->end();

            return;
        }
        $state = $this->conns[$c];
        $state['room'] = $key;
        $state['seat'] = $seat;
        $this->conns[$c] = $state;
        $this->layouts[$key] ??= $room->layoutVersion();
        $this->send($c, json_encode(['t' => 'welcome', 'seat' => $seat, 'room' => $claim['room'], 'layout' => $room->layout(), ...$room->privateFor($seat), ...$room->snapshot()], JSON_THROW_ON_ERROR));
    }
}
