<?php

namespace App\Http\Requests\Patient;

use App\Models\Patient;
use App\Support\NationalCode;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePatientProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['first_name', 'last_name'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }

        if (is_string($this->input('national_code'))) {
            $this->merge(['national_code' => PhoneNumber::toEnglishDigits(trim($this->input('national_code')))]);
        }
    }

    public function rules(): array
    {
        $patientId = $this->user()->patient?->id;

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'national_code' => ['sometimes', 'nullable', 'string', function ($attr, $value, $fail) use ($patientId) {
                if ($value === null) {
                    return;
                }
                if (! NationalCode::isValid($value)) {
                    return $fail('کد ملی معتبر نیست.');
                }
                $taken = Patient::where('national_code_hash', Patient::hashNationalCode($value))
                    ->where('id', '!=', $patientId)
                    ->exists();
                if ($taken) {
                    $fail('این کد ملی قابل استفاده نیست.');
                }
            }],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'gender' => ['sometimes', 'nullable', 'in:male,female'],
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'نام الزامی است.',
            'last_name.required' => 'نام خانوادگی الزامی است.',
            'birth_date.date_format' => 'تاریخ تولد باید به‌صورت YYYY-MM-DD (میلادی) باشد.',
            'birth_date.before' => 'تاریخ تولد معتبر نیست.',
            'birth_date.after' => 'تاریخ تولد معتبر نیست.',
            'gender.in' => 'جنسیت معتبر نیست.',
        ];
    }
}
