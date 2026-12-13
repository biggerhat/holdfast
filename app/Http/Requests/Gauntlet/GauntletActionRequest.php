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
            'type' => ['required', 'in:buy,sell,move,reroll,buy_xp,lock_shop,buy_item,equip,unequip,sell_item,ready,fight,collect,relic,skip_relic,event'],
            'index' => ['required_if:type,relic,event', 'integer', 'between:0,4'],
            'slot' => ['required_if:type,buy,buy_item', 'integer', 'between:0,4'],
            'item' => ['required_if:type,equip,sell_item', 'integer', 'between:0,20'],
            'itemSlot' => ['required_if:type,unequip', 'in:weapon,armor,accessory'],
            'from' => ['required_if:type,sell,move,unequip', 'array'],
            'from.zone' => ['required_with:from', 'in:bench,board'],
            'from.ref' => ['required_with:from'],
            'to' => ['required_if:type,move,equip', 'array'],
            'to.zone' => ['required_with:to', 'in:bench,board'],
            'to.ref' => ['required_with:to'],
        ];
    }
}
