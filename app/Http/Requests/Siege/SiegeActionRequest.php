<?php

namespace App\Http\Requests\Siege;

use Illuminate\Foundation\Http\FormRequest;

class SiegeActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the seat is checked by the controller (the seat cookie)
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:build,build_wall,sell_wall,upgrade,upgrade_wall,repair,repair_all,sell,place,start_wave,pick_boon,skip_boon,arm_ability,set_target,begin,vote,jam,skim,remove'],
            'kind' => ['required_if:type,build', 'in:tower,post,frost,mortar,arc,oil,moat,barricade,depot,mine'],
            'hex' => ['required_if:type,build,build_wall,sell_wall,upgrade,upgrade_wall,repair,sell,place,set_target,jam', 'string', 'regex:/^-?\d{1,2},-?\d{1,2}$/'],
            'mode' => ['required_if:type,set_target', 'string', 'max:20'],
            'seat' => ['required_if:type,vote,skim,remove', 'nullable', 'integer', 'between:0,8'],
            'boon' => ['required_if:type,pick_boon', 'string', 'max:40'],
            'to' => ['required_if:type,build_wall,sell_wall,upgrade_wall', 'nullable', 'string', 'regex:/^-?\d{1,2},-?\d{1,2}$/'],
        ];
    }
}
