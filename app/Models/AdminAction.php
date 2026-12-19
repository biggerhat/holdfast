<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing an administrator did (or the `holdfast:admin` command did, when `admin_id` is null): who, what, to what, when.
 *
 * @property int $id
 * @property ?int $admin_id
 * @property string $action
 * @property ?string $subject
 * @property string $summary
 * @property ?array<string, mixed> $meta
 * @property ?string $ip
 * @property ?Carbon $created_at
 */
class AdminAction extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
