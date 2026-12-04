<?php

namespace App\Filament\Admin\Resources\Doctors\RelationManagers;

use App\Rules\EndAfterStart;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ExceptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'exceptions';

    protected static ?string $title = 'مرخصی و استثناها';

    private const TYPES = ['off' => 'مرخصی', 'custom' => 'ساعت کاری متفاوت'];

    public function form(Schema $schema): Schema
    {
        $timeRequired = fn (Get $get, string $other) => $get('type') === 'custom' || filled($get($other));

        return $schema->components([
            DatePicker::make('date')->label('تاریخ (میلادی)')->required()
                ->minDate(fn (string $operation) => $operation === 'create'
                    ? now(config('booking.timezone'))->toDateString() : null),
            Select::make('type')->label('نوع')->options(self::TYPES)->default('off')->required()->live(),
            TimePicker::make('start_time')->label('از ساعت')->seconds(false)->live()
                ->required(fn (Get $get) => $timeRequired($get, 'end_time')),
            TimePicker::make('end_time')->label('تا ساعت')->seconds(false)->live()
                ->required(fn (Get $get) => $timeRequired($get, 'start_time'))
                ->rules([
                    fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        (new EndAfterStart($get('start_time')))->validate($attribute, $value, $fail);
                    },
                ])
                ->helperText('مرخصی بدون ساعت = کل روز. ثبت مرخصی، نوبت‌های موجود را لغو نمی‌کند.'),
            TextInput::make('reason')->label('دلیل')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        $warn = function (Model $record) {
            $n = $record->conflictingAppointmentsCount();
            if ($n > 0) {
                Notification::make()->warning()->persistent()
                    ->title("{$n} نوبت فعال در این بازه وجود دارد")
                    ->body('این نوبت‌ها لغو نشده‌اند؛ با بیماران هماهنگ کنید.')
                    ->send();
            }
        };

        return $table
            ->modifyQueryUsing(fn ($query) => $query->orderByDesc('date'))
            ->columns([
                TextColumn::make('date')->label('تاریخ')->date('Y-m-d'),
                TextColumn::make('type')->label('نوع')->badge()
                    ->formatStateUsing(fn (string $state) => self::TYPES[$state] ?? $state),
                TextColumn::make('start_time')->label('از')->time('H:i')->placeholder('کل روز'),
                TextColumn::make('end_time')->label('تا')->time('H:i')->placeholder('—'),
                TextColumn::make('conflicts')->label('نوبت فعال زیر مرخصی')
                    ->state(fn (Model $record) => $record->conflictingAppointmentsCount())
                    ->badge()->color(fn (int $state) => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('reason')->label('دلیل')->limit(40),
            ])
            ->headerActions([CreateAction::make()->after($warn)])
            ->recordActions([EditAction::make()->after($warn), DeleteAction::make()]);
    }
}
