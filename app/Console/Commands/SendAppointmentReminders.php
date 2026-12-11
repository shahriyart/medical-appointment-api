<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Jobs\SendAppointmentSms;
use App\Models\Appointment;
use App\Support\NotificationSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:send-reminders';

    protected $description = 'Queue reminder SMS for confirmed appointments starting within the configured lead time';

    public function handle(): int
    {
        if (! NotificationSettings::reminderEnabled()) {
            $this->info('Reminders are disabled.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now('UTC')->startOfSecond();
        $lead = NotificationSettings::reminderMinutes();
        $queued = 0;

        Appointment::query()
            ->where('status', AppointmentStatus::Confirmed->value)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addMinutes($lead))
            ->orderBy('starts_at')
            ->limit(200)
            ->get()
            // نوبتی که داخل خودِ بازه‌ی یادآوری رزرو شده، همین الان پیامک «ثبت» گرفته
            ->filter(fn (Appointment $a) => $a->created_at->lte($a->starts_at->subMinutes($lead)))
            ->each(function (Appointment $a) use ($now, &$queued) {
                // claim اتمیک: دو اجرای هم‌زمان یک نوبت را دوبار نمی‌فرستند
                $claimed = Appointment::query()
                    ->whereKey($a->id)
                    ->whereNull('reminder_sent_at')
                    ->where('status', AppointmentStatus::Confirmed->value)
                    ->update(['reminder_sent_at' => $now]);

                if ($claimed === 1) {
                    SendAppointmentSms::dispatch($a->id, SendAppointmentSms::REMINDER);
                    $queued++;
                }
            });

        $this->info("Queued {$queued} reminder(s).");

        return self::SUCCESS;
    }
}
