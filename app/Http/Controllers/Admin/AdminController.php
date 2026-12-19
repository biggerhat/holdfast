<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AdminLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Shared by the admin controllers: one shape for a page of rows, and one way to write the audit trail. */
abstract class AdminController extends Controller
{
    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  LengthAwarePaginator<int, T>  $p
     * @return array{items: list<mixed>, page: int, last_page: int, total: int, per_page: int}
     */
    protected function paged(LengthAwarePaginator $p, Closure $map): array
    {
        return ['items' => array_values($p->getCollection()->map($map)->all()), 'page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => $p->perPage()];
    }

    /** @param array<string, mixed> $meta */
    protected function log(Request $request, string $action, string $summary, ?string $subject = null, array $meta = []): void
    {
        $admin = $request->user();
        AdminLog::record($admin instanceof User ? $admin : null, $action, $summary, $subject, $meta, $request);
    }
}
