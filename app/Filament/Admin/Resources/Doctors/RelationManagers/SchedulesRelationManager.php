<?php

namespace App\Filament\Admin\Resources\Doctors\RelationManagers;

use App\Rules\NoOverlappingSchedule;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SchedulesRelationManager extends RelationManager
{
    protected static string $relationship = 'schedules';

    protected static ?string $title = 'برنامه‌ی هفتگی';

    public const DAYS = [
        0 => 'شنبه', 1 => 'یکشنبه', 2 => 'دوشنبه', 3 => 'سه‌شنبه',
        4 => 'چهارشنبه', 5 => 'پنجشنبه', 6 => 'جمعه',
    ];

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('day_of_week')->label('روز')->options(self::DAYS)->required()->live(),
            TimePicker::make('start_time')->label('شروع')->seconds(false)->required()->live(),
            TimePicker::make('end_time')->label('پایان')->seconds(false)->required()
                ->rules([
                    fn (Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                        (new NoOverlappingSchedule(
                            $this->getOwnerRecord()->getKey(),
                            $get('day_of_week'),
                            $get('start_time'),
                            $record?->getKey(),
                        ))->validate($attribute, $value, $fail);
                    },
                ]),
            TextInput::make('slot_minutes')->label('طول هر نوبت (دقیقه)')
                ->numeric()->minValue(5)->maxValue(120)->default(15)->required(),
            Toggle::make('is_active')->label('فعال')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->orderBy('day_of_week')->orderBy('start_time'))
            ->columns([
                TextColumn::make('day_of_week')->label('روز')->formatStateUsing(fn ($state) => self::DAYS[$state] ?? $state),
                TextColumn::make('start_time')->label('شروع')->time('H:i'),
                TextColumn::make('end_time')->label('پایان')->time('H:i'),
                TextColumn::make('slot_minutes')->label('طول نوبت'),
                IconColumn::make('is_active')->label('فعال')->boolean(),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
