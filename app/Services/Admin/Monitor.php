<?php

namespace App\Services\Admin;

use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * What the admin pages read to tell whether the site is well: who is here, what is being played, what has gone stale, and a health
 * check for every moving part (database, cache, queue, scheduler, the live game server, Reverb, disk, configuration).
 */
class Monitor
{
    /** Every kind of game the site hosts, with the name shown to people. */
    public const TYPES = [
        Game::TYPE_HOLDFAST => 'Holdfast', Game::TYPE_GAUNTLET => 'Gauntlet', Game::TYPE_TABLE => 'Gauntlet table', Game::TYPE_SKIRMISH => 'Skirmish',
        Game::TYPE_EXPEDITION => 'Expedition', Game::TYPE_SIEGE => 'Siege',
    ];

    /** An active game nobody has touched for this long (hours) is counted as stuck (a slow-paced game is judged by its own clock instead). */
    public const STUCK_HOURS = 6;

    /** @return array{users: int, guests: int} people with the site open in the last few minutes (from the session table) */
    public function online(int $minutes = 5): array
    {
        if (! Schema::hasTable('sessions')) {
            return ['users' => 0, 'guests' => 0];
        }
        $rows = DB::table('sessions')->where('last_activity', '>=', now()->subMinutes($minutes)->timestamp);

        return [
            'users' => (int) (clone $rows)->whereNotNull('user_id')->distinct()->count('user_id'),
            'guests' => (int) (clone $rows)->whereNull('user_id')->count(),
        ];
    }

    /** @return array<string, int> */
    public function users(): array
    {
        return [
            'total' => User::query()->count(),
            'last_day' => User::query()->where('created_at', '>=', now()->subDay())->count(),
            'last_week' => User::query()->where('created_at', '>=', now()->subWeek())->count(),
            'admins' => User::query()->where('is_admin', true)->count(),
            'suspended' => User::query()->whereNotNull('suspended_at')->count(),
        ];
    }

    /** @return list<array{type: string, name: string, lobby: int, active: int, finished_day: int, started_day: int, total: int}> */
    public function gameTypes(): array
    {
        $now = Game::query()->selectRaw('game_type, status, count(*) as c')->groupBy('game_type', 'status')->get();
        $finishedDay = Game::query()->selectRaw('game_type, count(*) as c')->where('status', Game::FINISHED)->where('updated_at', '>=', now()->subDay())->groupBy('game_type')->pluck('c', 'game_type');
        $startedDay = Game::query()->selectRaw('game_type, count(*) as c')->where('created_at', '>=', now()->subDay())->groupBy('game_type')->pluck('c', 'game_type');
        $out = [];
        foreach (self::TYPES as $type => $name) {
            $rows = $now->where('game_type', $type);
            $live = fn (array $statuses) => (int) $rows->whereIn('status', $statuses)->sum('c');
            $out[] = [
                'type' => $type, 'name' => $name, 'lobby' => $live([Game::LOBBY]), 'active' => $live([Game::ACTIVE, Game::DRAFTING, Game::DEPLOYING]),
                'finished_day' => (int) ($finishedDay[$type] ?? 0), 'started_day' => (int) ($startedDay[$type] ?? 0), 'total' => (int) $rows->sum('c'),
            ];
        }

        return $out;
    }

    /** Games still marked active that nobody has touched for hours (fast-paced) or whose clock ran out a while ago (slow-paced). */
    public function stuckGames(): int
    {
        return $this->stuckQuery()->count();
    }

    /** @return Builder<Game> */
    public function stuckQuery()
    {
        return Game::query()->where('status', Game::ACTIVE)->where(function ($q) {
            $q->where(fn ($f) => $f->where('turn_hours', 0)->where('updated_at', '<', now()->subHours(self::STUCK_HOURS)))
                ->orWhere(fn ($s) => $s->where('turn_hours', '>', 0)->where('turn_deadline', '<', now()->subMinutes(15)));
        });
    }

    /**
     * Per day for the last `$days`: new accounts, games started, games finished.
     *
     * @return list<array{date: string, signups: int, started: int, finished: int}>
     */
    public function series(int $days = 14): array
    {
        $from = now()->startOfDay()->subDays($days - 1);
        $count = fn ($query, string $column) => $query->where($column, '>=', $from)->selectRaw("date({$column}) as d, count(*) as c")->groupBy('d')->pluck('c', 'd');
        $signups = $count(User::query(), 'created_at');
        $started = $count(Game::query(), 'created_at');
        $finished = $count(Game::query()->where('status', Game::FINISHED), 'updated_at');
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i)->toDateString();
            $out[] = ['date' => $d, 'signups' => (int) ($signups[$d] ?? 0), 'started' => (int) ($started[$d] ?? 0), 'finished' => (int) ($finished[$d] ?? 0)];
        }

        return $out;
    }

    /** @return ?array<string, mixed> what the live game server last reported, or null when it has not (or not lately) */
    public function liveServer(): ?array
    {
        $s = Cache::get('holdfast.live_stats');

        return is_array($s) && now()->timestamp - (int) ($s['at'] ?? 0) < 20 ? $s : null;
    }

    /**
     * One line per moving part: `ok`, `warn`, `fail`, or `info` (nothing to check, said so).
     *
     * @return list<array{id: string, label: string, status: string, detail: string}>
     */
    public function health(): array
    {
        $c = [];
        $add = function (string $id, string $label, string $status, string $detail) use (&$c): void {
            $c[] = ['id' => $id, 'label' => $label, 'status' => $status, 'detail' => $detail];
        };

        try {
            $t = microtime(true);
            DB::select('select 1');
            $ms = round((microtime(true) - $t) * 1000, 1);
            $add('database', 'Database', $ms > 250 ? 'warn' : 'ok', DB::getDriverName()." · answered in {$ms} ms");
        } catch (Throwable $e) {
            $add('database', 'Database', 'fail', mb_substr($e->getMessage(), 0, 160));
        }

        try {
            Cache::put('holdfast.health_probe', 'x', 10);
            $add('cache', 'Cache', Cache::get('holdfast.health_probe') === 'x' ? 'ok' : 'fail', config('cache.default').' store');
        } catch (Throwable $e) {
            $add('cache', 'Cache', 'fail', mb_substr($e->getMessage(), 0, 160));
        }

        try {
            $pending = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
            $oldest = Schema::hasTable('jobs') ? DB::table('jobs')->min('created_at') : null;
            $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
            $wait = $oldest ? now()->timestamp - (int) $oldest : 0;
            $status = $failed > 0 || $wait > 300 ? 'warn' : 'ok';
            $add('queue', 'Queue', $status, config('queue.default')." · {$pending} waiting".($wait > 300 ? " (oldest {$this->age($wait)}: is a worker running?)" : '').", {$failed} failed");
        } catch (Throwable $e) {
            $add('queue', 'Queue', 'fail', mb_substr($e->getMessage(), 0, 160));
        }

        $slow = Game::query()->where('status', Game::ACTIVE)->where('turn_hours', '>', 0)->count();
        $tick = Cache::get('holdfast.async_tick_at');
        $age = $tick === null ? null : now()->timestamp - (int) $tick;
        $add('scheduler', 'Scheduler (slow-paced games)', $age === null ? ($slow === 0 ? 'info' : 'fail') : ($age < 900 ? 'ok' : ($slow === 0 ? 'warn' : 'fail')),
            ($age === null ? 'has never run' : "last ran {$this->age($age)} ago").", {$slow} slow-paced game(s) active");
        $tableTick = Cache::get('holdfast.table_tick_at');
        $tableAge = $tableTick === null ? null : now()->timestamp - (int) $tableTick;
        $add('table_tick', 'Scheduler (Gauntlet tables)', $tableAge === null ? 'info' : ($tableAge < 180 ? 'ok' : 'warn'), $tableAge === null ? 'has not run yet' : "last ran {$this->age($tableAge)} ago");

        if (! config('live.enabled')) {
            $add('live', 'Live game server', 'info', 'switched off (LIVE_ENABLED=false)');
        } elseif (($live = $this->liveServer()) === null) {
            $add('live', 'Live game server', 'fail', 'not reporting: is `php artisan live:serve` running? (/live and /delve cannot connect)');
        } else {
            $busy = $live['tick_p99_ms'] > $live['budget_ms'] * 0.5;
            $add('live', 'Live game server', $busy ? 'warn' : 'ok', "{$live['rooms']} room(s), {$live['connections']} connection(s), tick p99 {$live['tick_p99_ms']} ms of {$live['budget_ms']}");
        }

        if (config('broadcasting.default') !== 'reverb') {
            $add('reverb', 'Reverb (live updates)', 'info', 'broadcasting uses '.config('broadcasting.default'));
        } else {
            $host = in_array(config('reverb.servers.reverb.host'), ['0.0.0.0', null, ''], true) ? '127.0.0.1' : (string) config('reverb.servers.reverb.host');
            $port = (int) config('reverb.servers.reverb.port', 8080);
            $sock = @fsockopen($host, $port, $errno, $err, 0.4);
            if ($sock) {
                fclose($sock);
            }
            $add('reverb', 'Reverb (live updates)', $sock ? 'ok' : 'fail', $sock ? "accepting connections on {$host}:{$port}" : "nothing is listening on {$host}:{$port}: games will not update live");
        }

        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if ($free !== false && $total) {
            $pct = round($free / $total * 100);
            $add('disk', 'Disk', $pct < 5 ? 'fail' : ($pct < 15 ? 'warn' : 'ok'), "{$pct}% free (".round($free / 1073741824, 1).' GB)');
        }
        $logBytes = array_sum(array_map('filesize', glob(storage_path('logs/*.log')) ?: []));
        $add('logs', 'Log files', $logBytes > 200 * 1048576 ? 'warn' : 'ok', round($logBytes / 1048576, 1).' MB in storage/logs');

        $add('app', 'Application', app()->isProduction() && config('app.debug') ? 'fail' : 'ok', config('app.env').(config('app.debug') ? ', debug ON' : ', debug off').' · PHP '.PHP_VERSION.' · Laravel '.app()->version());
        $add('mail', 'Email', app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true) ? 'warn' : 'ok', 'mailer: '.config('mail.default').' (your-turn emails for slow-paced games go through it)');

        return $c;
    }

    /** @return array<string, int> */
    public function attention(): array
    {
        return [
            'stuck' => $this->stuckGames(),
            'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
        ];
    }

    public function age(int $seconds): string
    {
        return match (true) {
            $seconds < 90 => "{$seconds}s",
            $seconds < 5400 => round($seconds / 60).' min',
            $seconds < 129600 => round($seconds / 3600).' h',
            default => round($seconds / 86400).' days',
        };
    }

    /**
     * The newest entries of the Laravel log, newest first (reads only the end of the file).
     *
     * @return list<array{at: string, level: string, message: string, detail: string}>
     */
    public function logEntries(?string $level = null, int $limit = 80, int $bytes = 400_000): array
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];
        if ($files === []) {
            return [];
        }
        usort($files, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));
        $size = (int) filesize($files[0]);
        $h = fopen($files[0], 'rb');
        if ($h === false) {
            return [];
        }
        fseek($h, max(0, $size - $bytes));
        $text = (string) stream_get_contents($h);
        fclose($h);
        $parts = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[ T][\d:.+\-Z]+\] \w+\.\w+: )/m', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = [];
        foreach (array_reverse($parts) as $entry) {
            if (! preg_match('/^\[([^\]]+)\] \w+\.(\w+): (.*)$/s', $entry, $m)) {
                continue;
            }
            $lvl = strtolower($m[2]);
            if ($level !== null && $level !== '' && $lvl !== strtolower($level)) {
                continue;
            }
            [$first, $rest] = array_pad(explode("\n", $m[3], 2), 2, '');
            $out[] = ['at' => (string) Carbon::parse($m[1])->toDateTimeString(), 'level' => $lvl, 'message' => mb_substr($first, 0, 400), 'detail' => mb_substr(trim($rest), 0, 2000)];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }
}
