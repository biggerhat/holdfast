<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A site-wide setting an administrator can change without a deploy (key => JSON value).
 *
 * @property string $key
 * @property mixed $value
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'array'];
}
