<?php

namespace App\Http\Requests\Skirmish;

use Illuminate\Foundation\Http\FormRequest;

class SkirmishActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the seat is checked by the controller (the seat cookie)
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hex = 'regex:/^-?\d{1,2},-?\d{1,2}$/';

        return [
            'type' => ['required', 'in:move,attack,ability,end_turn'],
            'piece' => ['required_unless:type,end_turn', 'integer', 'between:0,11'],
            'to' => ['required_if:type,move', 'string', $hex],
            'target' => ['required_if:type,attack', 'nullable', 'string', $hex],
        ];
    }
}
