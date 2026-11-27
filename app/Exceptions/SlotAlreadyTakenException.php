<?php

namespace App\Exceptions;

use Throwable;

final class SlotAlreadyTakenException extends BookingException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            'این نوبت قبلاً رزرو شده است. لطفاً زمان دیگری انتخاب کنید.',
            'SLOT_ALREADY_TAKEN',
            409,
            $previous,
        );
    }
}
