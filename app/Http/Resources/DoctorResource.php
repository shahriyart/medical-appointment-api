<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Doctor
 * داده‌ی حداقلی و عمومی: شماره‌ی نظام پزشکی، user_id و تلفن برگردانده نمی‌شود.
 * فهرست بدون bio است؛ جزئیات (show) با bio.
 */
class DoctorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->user?->name,
            'specialty' => $this->specialty,
            'clinic_name' => $this->clinic_name,
            'clinic_address' => $this->clinic_address,
            'consultation_fee' => $this->consultation_fee, // ریال
            'photo_url' => $this->photoUrl(),
            'bio' => $this->when($request->route('doctor') !== null, $this->bio),
        ];
    }
}
