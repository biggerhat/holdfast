<?php

namespace App\Http\Requests\Games;

use App\Game\Cards\CardRegistry;
use App\Game\Sim\Bot;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LoadoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $registry = app(CardRegistry::class);

        return [
            'champion' => ['required', Rule::in($registry->componentIds('champions'))],
            'coach' => ['required', Rule::in($registry->componentIds('coaches'))],
            'sponsor' => ['required', Rule::in($registry->componentIds('sponsors'))],
            // set when the host edits a bot instead of their own seat
            'seat' => ['nullable', 'integer', 'between:1,6'],
            'style' => ['nullable', Rule::in(Bot::STYLES)],
            'level' => ['nullable', Rule::in(Bot::LEVELS)],
        ];
    }
}
