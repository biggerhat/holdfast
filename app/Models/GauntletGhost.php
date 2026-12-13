<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $game_id
 * @property int $seed
 * @property ?int $user_id
 * @property string $name
 * @property int $round
 * @property int $power
 * @property list<array{unit: string, hex: string, star: int, items?: array<string, string>}> $units
 * @property list<string> $walls
 * @property ?array{commander: string, coach: string, sponsor: string} $picks
 */
class GauntletGhost extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['units' => 'array', 'walls' => 'array', 'picks' => 'array'];
    }
}
