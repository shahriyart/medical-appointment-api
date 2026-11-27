<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * همه‌ی زمان‌ها UTC هستند (app.timezone باید UTC بماند).
 * ستون active_slot تولیدشده توسط دیتابیس است و هرگز مقداردهی نمی‌شود.
 */
class Appointment extends Model
{
    protected $fillable = [
        'doctor_id',
        'patient_id',
        'starts_at',
        'ends_at',
        'status',
        'hold_expires_at',
        'idempotency_key',
        'cancelled_at',
        'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'hold_expires_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** نوبت‌های «فعال»: تمام‌نشده و confirmed یا pending با hold معتبر (یا pending دستی بدون انقضا). */
    public function scopeActive(Builder $query, DateTimeInterface $now): void
    {
        $query->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
            ->where('ends_at', '>', $now)
            ->where(function (Builder $q) use ($now) {
                $q->where('status', AppointmentStatus::Confirmed->value)
                    ->orWhereNull('hold_expires_at')
                    ->orWhere('hold_expires_at', '>', $now);
            });
    }

    /** holdهای منقضی‌شده‌ای که هنوز pending مانده‌اند. مرز (<=) مکمل شرط (>) در SlotGenerator است. */
    public function scopeExpiredHold(Builder $query, DateTimeInterface $now): void
    {
        $query->where('status', AppointmentStatus::Pending->value)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', $now);
    }
}
