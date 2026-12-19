<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminAction;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends AdminController
{
    public function __invoke(): Response
    {
        $page = AdminAction::query()->with('admin:id,name')->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('Admin/Audit', [
            'actions' => $this->paged($page, fn (AdminAction $a) => [
                'id' => $a->id, 'action' => $a->action, 'summary' => $a->summary, 'by' => $a->admin ? $a->admin->name : 'command line', 'ip' => $a->ip, 'at' => $a->created_at?->toIso8601String(),
            ]),
        ]);
    }
}
