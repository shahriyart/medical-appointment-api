<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;

class VerifyOtpRequest extends SendOtpRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => PhoneNumber::toEnglishDigits($code)]);
        }
    }

    public function rules(): array
    {
        return parent::rules() + [
            'code' => ['required', 'string', 'digits:'.config('otp.length')],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'code.required' => 'کد تأیید الزامی است.',
            'code.digits' => 'کد تأیید باید :digits رقم باشد.',
        ];
    }
}
