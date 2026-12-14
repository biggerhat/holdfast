<?php

namespace App\Http\Requests\Skirmish;

use App\Game\Skirmish\SkirmishRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Three different Champions, and for a new skirmish who to play against; for joining, a name. */
class SkirmishTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = SkirmishRules::default();

        return [
            'team' => ['required', 'array', 'size:'.$rules->teamSize()],
            'team.*' => ['required', 'string', 'distinct', Rule::in($rules->championIds())],
            'opponent' => ['sometimes', 'in:normal,easy,friend'],
            'name' => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }
}
