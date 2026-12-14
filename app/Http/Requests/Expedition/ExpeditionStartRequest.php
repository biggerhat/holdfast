<?php

namespace App\Http\Requests\Expedition;

use App\Game\Skirmish\SkirmishRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpeditionStartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['champion' => ['required', 'string', Rule::in(SkirmishRules::default()->championIds())]];
    }
}
