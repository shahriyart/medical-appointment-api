<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DoctorIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** q یا specialty خالی (null) یعنی «بدون فیلتر». */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'min:2', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.min' => 'برای جستجو حداقل ۲ حرف وارد کنید.',
            'per_page.between' => 'تعداد در هر صفحه باید بین 1 تا 50 باشد.',
        ];
    }

    /** جستجوی نام: «ي/ك» عربی را به «ی/ک» فارسی تبدیل می‌کند. */
    public function nameQuery(): ?string
    {
        $q = $this->validated('q');

        return $q === null ? null : trim(strtr($q, ['ي' => 'ی', 'ك' => 'ک']));
    }
}
