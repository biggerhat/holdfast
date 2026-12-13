<?php

namespace App\Http\Requests\Gauntlet;

use Illuminate\Foundation\Http\FormRequest;

class GauntletActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // which seat is acting is checked by the controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:buy,sell,move,reroll,buy_xp,lock_shop,ready,fight,collect,relic,skip_relic,event'],
            'index' => ['required_if:type,relic,event', 'integer', 'between:0,4'],
            'slot' => ['required_if:type,buy', 'integer', 'between:0,4'],
            'from' => ['required_if:type,sell,move', 'array'],
            'from.zone' => ['required_with:from', 'in:bench,board'],
            'from.ref' => ['required_with:from'],
            'to' => ['required_if:type,move', 'array'],
            'to.zone' => ['required_with:to', 'in:bench,board'],
            'to.ref' => ['required_with:to'],
        ];
    }
}
