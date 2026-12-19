<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Monitor;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends AdminController
{
    public function __invoke(Monitor $monitor): Response
    {
        $health = $monitor->health();

        return Inertia::render('Admin/Index', [
            'online' => $monitor->online(),
            'users' => $monitor->users(),
            'types' => $monitor->gameTypes(),
            'series' => $monitor->series(14),
            'attention' => $monitor->attention(),
            'problems' => array_values(array_filter($health, fn (array $c) => in_array($c['status'], ['warn', 'fail'], true))),
            'live' => $monitor->liveServer(),
            'stuck_hours' => Monitor::STUCK_HOURS,
        ]);
    }
}
