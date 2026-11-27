<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MyAppointmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'scope' => ['sometimes', 'in:upcoming,past'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }
}
