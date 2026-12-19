<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class UsersController extends AdminController
{
    public function index(Request $request): Response
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:60'], 'show' => ['nullable', 'in:admins,suspended']]);
        $query = User::query()->withCount('seats')
            ->when(trim((string) ($f['q'] ?? '')) !== '', function ($q) use ($f) {
                $term = trim((string) $f['q']);
                $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
            })
            ->when(($f['show'] ?? null) === 'admins', fn ($q) => $q->where('is_admin', true))
            ->when(($f['show'] ?? null) === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'));
        $page = $query->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('Admin/Users', [
            'users' => $this->paged($page, fn (User $u) => $this->row($u) + ['games' => (int) $u->seats_count]),
            'filters' => ['q' => $f['q'] ?? '', 'show' => $f['show'] ?? ''],
        ]);
    }

    public function show(User $user): Response
    {
        $seats = $user->seats()->with('game:id,uuid,game_type,status,mode,updated_at')->latest('id')->limit(15)->get();

        return Inertia::render('Admin/User', [
            'person' => $this->row($user) + ['rating' => $user->rating, 'rated_games' => $user->rated_games, 'rated_wins' => $user->rated_wins, 'games' => $user->seats()->count()],
            'recent' => $seats->filter(fn ($s) => $s->game !== null)->map(fn ($s) => [
                'uuid' => $s->game->uuid, 'type' => $s->game->game_type, 'status' => $s->game->status, 'mode' => $s->game->mode, 'as' => $s->name, 'updated_at' => $s->game->updated_at?->toIso8601String(),
            ])->values(),
            'online' => Schema::hasTable('sessions') && DB::table('sessions')->where('user_id', $user->id)->where('last_activity', '>=', now()->subMinutes(5)->timestamp)->exists(),
            'me' => $this->me(),
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'You cannot suspend yourself.');
        $user->forceFill(['suspended_at' => now()])->save();
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();   // signed out everywhere, now
        }
        $this->log($request, 'user.suspend', "Suspended {$user->name} ({$user->email})", "user:{$user->id}");

        return back()->with('status', 'The account is suspended.');
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        $user->forceFill(['suspended_at' => null])->save();
        $this->log($request, 'user.restore', "Lifted the suspension of {$user->name} ({$user->email})", "user:{$user->id}");

        return back()->with('status', 'The suspension is lifted.');
    }

    public function admin(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'You cannot change your own access; ask another administrator.');
        $make = $request->boolean('admin');
        $user->forceFill(['is_admin' => $make])->save();
        $this->log($request, $make ? 'admin.grant' : 'admin.revoke', ($make ? 'Made ' : 'Removed admin from ')."{$user->name} ({$user->email})".($make ? ' an administrator' : ''), "user:{$user->id}");

        return back()->with('status', $make ? 'They are now an administrator.' : 'They are no longer an administrator.');
    }

    private function me(): int
    {
        return (int) auth()->id();
    }

    /** @return array<string, mixed> */
    private function row(User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_admin' => $u->is_admin, 'suspended_at' => $u->suspended_at?->toIso8601String(),
            'created_at' => $u->created_at?->toIso8601String(), 'verified' => $u->email_verified_at !== null,
        ];
    }
}
