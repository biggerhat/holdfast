<?php

namespace App\Services\Admin;

use App\Models\AdminAction;
use App\Models\User;
use Illuminate\Http\Request;

/** The audit trail: every change an administrator makes is written here, with who did it and from where. */
class AdminLog
{
    /** @param array<string, mixed> $meta */
    public static function record(?User $admin, string $action, string $summary, ?string $subject = null, array $meta = [], ?Request $request = null): AdminAction
    {
        return AdminAction::create([
            'admin_id' => $admin?->id, 'action' => $action, 'subject' => $subject, 'summary' => mb_substr($summary, 0, 255),
            'meta' => $meta ?: null, 'ip' => $request?->ip(), 'created_at' => now(),
        ]);
    }
}
