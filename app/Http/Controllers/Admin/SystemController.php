<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Announcement;
use App\Services\Admin\Monitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SystemController extends AdminController
{
    public function index(Monitor $monitor): Response
    {
        $failed = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->orderByDesc('id')->limit(20)->get()->map(function ($j) {
                $payload = json_decode((string) $j->payload, true);

                return ['uuid' => $j->uuid, 'queue' => $j->queue, 'job' => is_array($payload) ? ($payload['displayName'] ?? '?') : '?', 'failed_at' => $j->failed_at, 'error' => mb_substr(strtok((string) $j->exception, "\n") ?: '', 0, 300)];
            })->values()
            : [];

        return Inertia::render('Admin/System', [
            'health' => $monitor->health(),
            'live' => $monitor->liveServer(),
            'failed' => $failed,
            'failed_total' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'announcement' => Announcement::settings(),
        ]);
    }

    public function announce(Request $request): RedirectResponse
    {
        $d = $request->validate(['message' => ['nullable', 'string', 'max:280'], 'level' => ['required', 'in:info,warning'], 'enabled' => ['required', 'boolean']]);
        $message = trim((string) ($d['message'] ?? ''));
        Announcement::set($message, $d['level'], (bool) $d['enabled'] && $message !== '');
        $this->log($request, 'announcement', $d['enabled'] && $message !== '' ? "Posted a site banner: {$message}" : 'Took the site banner down');

        return back()->with('status', 'The banner was saved.');
    }

    public function retry(Request $request, string $uuid): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->log($request, 'queue.retry', "Retried failed job {$uuid}", "job:{$uuid}");

        return back()->with('status', 'The job is back on the queue.');
    }

    public function retryAll(Request $request): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);
        $this->log($request, 'queue.retry', 'Retried every failed job');

        return back()->with('status', 'Every failed job is back on the queue.');
    }

    public function forget(Request $request, string $uuid): RedirectResponse
    {
        Artisan::call('queue:forget', ['id' => $uuid]);
        $this->log($request, 'queue.forget', "Deleted failed job {$uuid}", "job:{$uuid}");

        return back()->with('status', 'The failed job was deleted.');
    }
}
