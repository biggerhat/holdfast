<?php

namespace App\Http\Requests\Games;

use App\Game\Board\Maps;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => [Rule::requiredIf(fn () => $this->user() === null), 'nullable', 'string', 'max:40'],
            'max_players' => ['required', 'integer', 'between:2,6'],
            'mode' => ['nullable', Rule::in(['standard', 'draft'])],
            'deploy_choice' => ['nullable', 'boolean'],
            'team_mode' => ['nullable', 'boolean'],
            'turn_hours' => ['nullable', Rule::in([0, 24, 72])],
            'map' => ['nullable', 'string', Rule::in(array_keys(Maps::NAMES))],
        ];
    }
}
