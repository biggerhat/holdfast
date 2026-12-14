<?php

namespace App\Http\Requests\Expedition;

use Illuminate\Foundation\Http\FormRequest;

class ExpeditionActionRequest extends FormRequest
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
            'type' => ['required', 'in:go,pick,buy,rest,choose,leave,move,attack,ability,end_turn'],
            'node' => ['required_if:type,go', 'integer', 'between:0,99'],
            'index' => ['required_if:type,pick,buy,choose', 'integer', 'between:0,9'],
            'piece' => ['required_if:type,move,attack,ability', 'integer', 'between:0,15'],
            'to' => ['required_if:type,move', 'string', $hex],
            'target' => ['required_if:type,attack', 'nullable', 'string', $hex],
        ];
    }
}
