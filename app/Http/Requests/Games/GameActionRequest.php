<?php

namespace App\Http\Requests\Games;

use Illuminate\Foundation\Http\FormRequest;

class GameActionRequest extends FormRequest
{
    private const HEX = '/^-?\d{1,2},-?\d{1,2}$/';

    public function authorize(): bool
    {
        return true; // which seat is acting is checked by the controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:move,deploy_drone,move_drone,play_card,respawn,end_turn,charge,cash_in,pitch,react,pass_reaction,skip_response,contest,bid,concede,build,take_structure'],
            'mode' => ['required_if:type,take_structure', 'in:capture,dismantle'],
            'kind' => ['required_if:type,build', 'in:tower,depot,barricade'],
            'toward' => ['nullable', 'string', 'regex:'.self::HEX],
            'path' => ['required_if:type,move', 'array', 'min:1', 'max:12'],
            'path.*' => ['string', 'regex:'.self::HEX],
            // negative ids are the signature cards on the Champion sheet (-1 Action, -2 Reaction)
            'instance' => ['required_if:type,play_card,react,charge,cash_in,pitch', 'integer', 'min:-2'],
            'amount' => ['required_if:type,charge', 'integer', 'min:1', 'max:20'],
            'target_item' => ['nullable', 'integer', 'min:1'],
            'target_player' => ['nullable', 'integer', 'between:1,6'],
            'target_hex' => ['nullable', 'string', 'regex:'.self::HEX],
            'bid' => ['required_if:type,contest,bid', 'integer', 'min:1', 'max:40'],
            'pitch' => ['nullable', 'array', 'max:4'],
            'pitch.*' => ['integer'],
            'lose' => ['nullable', 'array', 'max:20'],
            'lose.*' => ['string', 'regex:'.self::HEX],
            'from' => ['required_if:type,move_drone', 'string', 'regex:'.self::HEX],
            'hex' => ['required_if:type,respawn,deploy_drone,move_drone,build,take_structure', 'string', 'regex:'.self::HEX],
        ];
    }
}
