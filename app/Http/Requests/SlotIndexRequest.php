<?php

namespace App\Http\Requests;

use DateTimeImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class SlotIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $from = new DateTimeImmutable($this->input('from'));
            $to = new DateTimeImmutable($this->input('to'));
            $days = (int) $from->diff($to)->days + 1;
            $max = (int) config('booking.max_range_days');

            if ($days > $max) {
                $v->errors()->add('to', "بازه‌ی انتخابی نباید بیشتر از {$max} روز باشد.");
            }
        });
    }
}
