<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class HoldAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum؛ بیمار از کاربر لاگین‌شده گرفته می‌شود، نه از ورودی
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            // همان مقدار starts_at خروجی API اسلات‌ها (با offset)
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP,Y-m-d\TH:i:sp'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'هدر Idempotency-Key الزامی است.',
            'idempotency_key.regex' => 'هدر Idempotency-Key باید ۸ تا ۶۴ کاراکتر (حروف انگلیسی، عدد، - و _) باشد.',
        ];
    }

    public function startsAtUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('starts_at'))->utc();
    }
}
