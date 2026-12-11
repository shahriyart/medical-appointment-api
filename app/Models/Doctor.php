<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Doctor extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // با عوض‌شدن یا حذف عکس، فایل قبلی روی دیسک نماند
        static::updated(function (Doctor $doctor) {
            $old = $doctor->getOriginal('photo_path');

            if ($doctor->wasChanged('photo_path') && filled($old)) {
                Storage::disk('doctor_photos')->delete($old);
            }
        });
    }

    public function photoUrl(): ?string
    {
        return filled($this->photo_path)
            ? Storage::disk('doctor_photos')->url($this->photo_path)
            : null;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany 
    { 
        return $this->hasMany(DoctorSchedule::class); 
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(ScheduleException::class);
    }
}
