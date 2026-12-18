<?php

namespace App\Http\Requests\Siege;

use App\Game\Siege\ActionType;
use App\Game\Siege\SiegeRules;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Game\SeatResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiegeActionRequest extends FormRequest
{
    private ?Seat $seat = null;

    /** Only someone with a seat at this siege may act on it (the seat cookie, or the signed-in player). */
    public function authorize(): bool
    {
        $game = $this->route('game');
        abort_unless($game instanceof Game && $game->game_type === Game::TYPE_SIEGE, 404);
        $this->seat = app(SeatResolver::class)->resolve($this, $game);

        return $this->seat !== null;
    }

    /** The seat that sent it (set by `authorize`). */
    public function seat(): Seat
    {
        return $this->seat ?? abort(403);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ActionType::class)],
            'kind' => ['required_if:type,build', Rule::in(array_keys(SiegeRules::default()->d['structures']))],
            'hex' => ['required_if:type,build,build_wall,sell_wall,upgrade,upgrade_wall,repair,sell,place,set_target,jam', 'string', 'regex:/^-?\d{1,2},-?\d{1,2}$/'],
            'mode' => ['required_if:type,set_target', 'string', 'max:20'],
            'seat' => ['required_if:type,vote,skim,remove', 'nullable', 'integer', 'between:0,8'],
            'boon' => ['required_if:type,pick_boon', 'string', 'max:40'],
            'to' => ['required_if:type,build_wall,sell_wall,upgrade_wall', 'nullable', 'string', 'regex:/^-?\d{1,2},-?\d{1,2}$/'],
        ];
    }
}
