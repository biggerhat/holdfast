<?php

namespace App\Http\Requests\Gauntlet;

use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a person plays at a Gauntlet table (Commander, Coach, Sponsor), their name when they join, and for a new table its shop timer and difficulty. */
class TablePicksRequest extends FormRequest
{
    /** Shop timers a table may have, in seconds (0 is none: the round waits for everyone). */
    public const TIMERS = [0, 90, 180, 300];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $picks = app(Picks::class);

        return [
            'commander' => ['required', Rule::in($picks->ids('commanders'))],
            'coach' => ['required', Rule::in($picks->ids('coaches'))],
            'sponsor' => ['required', Rule::in($picks->ids('sponsors'))],
            'name' => ['sometimes', 'nullable', 'string', 'max:40'],
            'shop_seconds' => ['sometimes', 'nullable', Rule::in(self::TIMERS)],
            'difficulty' => ['sometimes', 'nullable', Rule::in(array_keys(Rules::DIFFICULTIES))],
        ];
    }

    /** @return array{commander: string, coach: string, sponsor: string} */
    public function picks(): array
    {
        return ['commander' => $this->validated('commander'), 'coach' => $this->validated('coach'), 'sponsor' => $this->validated('sponsor')];
    }
}
