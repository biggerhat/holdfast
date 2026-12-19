<?php

namespace App\Console\Commands;

use App\Game\Live\LiveServer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use React\EventLoop\Loop;

class LiveServe extends Command
{
    protected $signature = 'live:serve {--host= : the address to listen on} {--port= : the port}';

    protected $description = 'Run the real-time game server (the spike): rooms in memory, stepped ten times a second.';

    public function handle(): int
    {
        $host = $this->option('host') ?: config('live.host');
        $port = (int) ($this->option('port') ?: config('live.port'));
        $loop = Loop::get();
        $server = new LiveServer($loop, (string) config('app.key'), fn (string $line) => $this->line(now()->format('H:i:s').' '.$line));
        $started = time();
        $server->publish = fn (array $stats) => Cache::put('holdfast.live_stats', [...$stats, 'at' => time(), 'started' => $started], 60);
        $server->listen("{$host}:{$port}");
        $this->info("Live game server on {$host}:{$port}");
        pcntl_async_signals(true);
        foreach ([SIGINT, SIGTERM] as $signal) {
            pcntl_signal($signal, function () use ($server, $loop): void {
                $server->close();
                $loop->stop();
            });
        }
        $loop->run();

        return self::SUCCESS;
    }
}
