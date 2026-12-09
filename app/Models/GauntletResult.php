<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property ?int $user_id
 * @property string $name
 * @property int $rounds
 * @property bool $won
 * @property int $hp
 * @property ?array{commander: string, coach: string, sponsor: string} $picks
 */
class GauntletResult extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['won' => 'boolean', 'picks' => 'array'];
    }
}
