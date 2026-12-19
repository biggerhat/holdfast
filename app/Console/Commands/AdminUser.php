<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Admin\AdminLog;
use Illuminate\Console\Command;

class AdminUser extends Command
{
    protected $signature = 'holdfast:admin {email? : the email of an existing account} {--revoke : take admin away instead of giving it} {--list : list the administrators}';

    protected $description = 'Make the account with this email an administrator (or revoke it, or list them).';

    public function handle(): int
    {
        if ($this->option('list')) {
            $admins = User::query()->where('is_admin', true)->orderBy('id')->get(['id', 'name', 'email', 'suspended_at']);
            $this->table(['id', 'name', 'email', 'suspended'], $admins->map(fn (User $u) => [$u->id, $u->name, $u->email, $u->isSuspended() ? 'yes' : ''])->all());

            return self::SUCCESS;
        }
        $email = (string) $this->argument('email');
        if ($email === '') {
            $this->error('Give the email of an account, or use --list.');

            return self::FAILURE;
        }
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
        if ($user === null) {
            $this->error("No account has the email {$email}. They need to register first.");

            return self::FAILURE;
        }
        if ($this->option('revoke')) {
            if (! $user->is_admin) {
                $this->info("{$user->email} is not an administrator.");

                return self::SUCCESS;
            }
            if (User::query()->where('is_admin', true)->count() === 1 && ! $this->confirm('This is the only administrator. Revoke anyway?')) {
                return self::FAILURE;
            }
            $user->forceFill(['is_admin' => false])->save();
            AdminLog::record(null, 'admin.revoke', "Admin revoked from {$user->name} (command line)", "user:{$user->id}");
            $this->info("{$user->email} is no longer an administrator.");

            return self::SUCCESS;
        }
        if ($user->is_admin) {
            $this->info("{$user->email} is already an administrator.");

            return self::SUCCESS;
        }
        $user->forceFill(['is_admin' => true])->save();
        AdminLog::record(null, 'admin.grant', "Admin granted to {$user->name} (command line)", "user:{$user->id}");
        $this->info("{$user->email} is now an administrator. They can open /admin.");

        return self::SUCCESS;
    }
}
