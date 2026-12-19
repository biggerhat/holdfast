<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Monitor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LogsController extends AdminController
{
    public function __invoke(Request $request, Monitor $monitor): Response
    {
        $level = $request->validate(['level' => ['nullable', 'in:error,warning,critical,info,debug']])['level'] ?? '';

        return Inertia::render('Admin/Logs', ['entries' => $monitor->logEntries($level ?: null), 'level' => $level]);
    }
}
