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
            'type' => ['required', 'in:build,upgrade,sell,place,start_wave'],
            'kind' => ['required_if:type,build', 'in:tower,barricade,depot,mine'],
            'hex' => ['required_if:type,build,upgrade,sell,place', 'string', 'regex:/^-?\d{1,2},-?\d{1,2}$/'],
        ];
    }
}
