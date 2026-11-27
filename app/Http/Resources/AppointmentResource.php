<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Appointment
 * داده‌ی حداقلی: notes و اطلاعات بیمار برگردانده نمی‌شود.
 */
class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'starts_at' => $this->local($this->starts_at),
            'ends_at' => $this->local($this->ends_at),
            'hold_expires_at' => $this->status === AppointmentStatus::Pending
                ? $this->local($this->hold_expires_at)
                : null,
            'cancelled_at' => $this->local($this->cancelled_at),
            'doctor' => $this->whenLoaded('doctor', fn () => [
                'id' => $this->doctor->id,
                'name' => $this->doctor->user?->name,
                'specialty' => $this->doctor->specialty,
                'clinic_name' => $this->doctor->clinic_name,
            ]),
        ];
    }

    private function local(?DateTimeInterface $time): ?string
    {
        return $time?->setTimezone(new \DateTimeZone(config('booking.timezone')))->format('c');
    }
}
