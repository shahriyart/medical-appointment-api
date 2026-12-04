<?php

namespace App\Filament\Admin\Resources\Appointments;

use App\Enums\AppointmentStatus;
use App\Exceptions\BookingException;
use App\Exceptions\SlotAlreadyTakenException;
use App\Filament\Admin\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Services\Booking\BookingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * فقط‌خواندنی + بستن نوبت (completed / no_show).
 * ثبت و لغو نوبت فقط از طریق BookingService انجام می‌شود (همان منطق hold/confirm/cancel و قفل رزرو)، نه رکورد مستقیم.
 */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $modelLabel = 'نوبت';

    protected static ?string $pluralModelLabel = 'نوبت‌ها';

    public const STATUS_LABELS = [
        'pending' => 'در انتظار', 'confirmed' => 'تأییدشده', 'cancelled' => 'لغو‌شده',
        'completed' => 'انجام‌شده', 'no_show' => 'عدم حضور',
    ];

    private const STATUS_COLORS = [
        'pending' => 'warning', 'confirmed' => 'info', 'cancelled' => 'gray',
        'completed' => 'success', 'no_show' => 'danger',
    ];

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['admin', 'secretary'], true);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $tz = config('booking.timezone');
        $closable = fn (Appointment $record) => $record->status === AppointmentStatus::Confirmed && $record->starts_at->isPast();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['doctor.user', 'patient']))
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label('زمان (تهران)')->dateTime('Y-m-d H:i', $tz)->sortable(),
                TextColumn::make('doctor.user.name')->label('پزشک'),
                TextColumn::make('patient_name')->label('بیمار')
                    ->state(fn (Appointment $record) => trim("{$record->patient?->first_name} {$record->patient?->last_name}") ?: '—')
                    ->description(fn (Appointment $record) => $record->patient?->phone)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('patient', fn ($patient) => $patient
                        ->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%"))),
                TextColumn::make('status')->label('وضعیت')->badge()
                    ->formatStateUsing(fn ($state) => self::STATUS_LABELS[$state->value] ?? $state->value)
                    ->color(fn ($state) => self::STATUS_COLORS[$state->value] ?? 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->label('وضعیت')->options(self::STATUS_LABELS),
                SelectFilter::make('doctor_id')->label('پزشک')
                    ->options(fn () => Doctor::with('user')->get()->pluck('user.name', 'id')->all()),
                Filter::make('today')->label('امروز')->query(function (Builder $query) use ($tz) {
                    $from = now($tz)->startOfDay();

                    return $query->where('starts_at', '>=', $from->copy()->utc())
                        ->where('starts_at', '<', $from->copy()->addDay()->utc());
                }),
                Filter::make('upcoming')->label('آینده')->query(fn (Builder $query) => $query->where('starts_at', '>=', now())),
            ])
            ->recordActions([
                Action::make('complete')->label('انجام شد')->color('success')->requiresConfirmation()
                    ->visible($closable)
                    ->action(fn (Appointment $record) => $record->update(['status' => AppointmentStatus::Completed])),
                Action::make('no_show')->label('عدم حضور')->color('danger')->requiresConfirmation()
                    ->visible($closable)
                    ->action(fn (Appointment $record) => $record->update(['status' => AppointmentStatus::NoShow])),
                Action::make('cancel')->label('لغو نوبت')->color('gray')->requiresConfirmation()
                    ->visible(fn (Appointment $record) => in_array($record->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)
                        && $record->ends_at->isFuture())
                    ->action(function (Appointment $record, BookingService $booking) {
                        try {
                            $booking->cancel($record->id, (int) auth()->id(), ignoreDeadline: true);
                        } catch (BookingException|SlotAlreadyTakenException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();

                            return;
                        }
                        Notification::make()->success()->title('نوبت لغو شد.')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAppointments::route('/')];
    }
}
