<?php

namespace App\Filament\Admin\Resources\Appointments\Pages;

use App\Exceptions\BookingException;
use App\Exceptions\SlotAlreadyTakenException;
use App\Filament\Admin\Resources\Appointments\AppointmentResource;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\Booking\BookingService;
use App\Services\Booking\SlotGenerator;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ListAppointments extends ListRecords
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        $tz = config('booking.timezone');
        $resetSlot = fn (Set $set) => $set('slot', null);
        $patientLabel = fn (Patient $patient) => trim("{$patient->first_name} {$patient->last_name}") . " — {$patient->phone}";

        return [
            Action::make('book')->label('ثبت نوبت')->icon('heroicon-o-plus')
                ->schema([
                    Select::make('patient_id')->label('بیمار')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Patient::query()
                            ->where(fn ($query) => $query
                                ->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%"))
                            ->limit(20)->get()
                            ->mapWithKeys(fn (Patient $patient) => [$patient->id => $patientLabel($patient)])->all())
                        ->getOptionLabelUsing(fn ($value): ?string => ($patient = Patient::find($value)) ? $patientLabel($patient) : null)
                        ->helperText('بیمار باید قبلاً در بخش «بیماران» ثبت شده باشد.'),
                    Select::make('doctor_id')->label('پزشک')->required()->live()
                        ->options(fn () => Doctor::query()->where('is_active', true)->with('user')->get()
                            ->pluck('user.name', 'id')->all())
                        ->afterStateUpdated($resetSlot),
                    DatePicker::make('date')->label('تاریخ (میلادی)')->required()->live()
                        ->minDate(now($tz)->toDateString())
                        ->afterStateUpdated($resetSlot),
                    Select::make('slot')->label('ساعت (تهران)')->required()
                        ->options(function (Get $get) use ($tz): array {
                            $doctorId = $get('doctor_id');
                            $date = $get('date');
                            if (blank($doctorId) || blank($date)) {
                                return [];
                            }

                            return collect(app(SlotGenerator::class)->generate((int) $doctorId, $date, $date))
                                ->mapWithKeys(fn (array $slot) => [
                                    $slot['starts_at']->format('Y-m-d\TH:i:sP') =>
                                        Carbon::instance($slot['starts_at'])->setTimezone($tz)->format('H:i'),
                                ])->all();
                        })
                        ->helperText('فقط ساعت‌های خالی نمایش داده می‌شود.'),
                ])
                ->action(function (array $data, BookingService $booking) {
                    try {
                        $hold = $booking->hold(
                            (int) $data['doctor_id'],
                            (int) $data['patient_id'],
                            CarbonImmutable::parse($data['slot'])->utc(),
                            'staff-' . Str::uuid()->toString(),
                        );
                        $booking->confirm($hold->id);
                    } catch (BookingException|SlotAlreadyTakenException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('نوبت ثبت شد.')->send();
                }),
        ];
    }
}
