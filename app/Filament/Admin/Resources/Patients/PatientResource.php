<?php

namespace App\Filament\Admin\Resources\Patients;

use App\Filament\Admin\Resources\Patients\Pages\CreatePatient;
use App\Filament\Admin\Resources\Patients\Pages\EditPatient;
use App\Filament\Admin\Resources\Patients\Pages\ListPatients;
use App\Models\Patient;
use App\Rules\NormalizedPhone;
use App\Support\NationalCode;
use App\Support\PhoneNumber;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PatientResource extends Resource
{
    protected static ?string $model = Patient::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $modelLabel = 'بیمار';

    protected static ?string $pluralModelLabel = 'بیماران';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['admin', 'secretary'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('first_name')->label('نام')->required()->maxLength(100),
            TextInput::make('last_name')->label('نام خانوادگی')->required()->maxLength(100),
            TextInput::make('phone')->label('موبایل')->required()
                ->rules([new NormalizedPhone])
                ->extraInputAttributes(['dir' => 'ltr']),
            // کد ملی هیچ‌وقت در فرم نمایش داده نمی‌شود (حداقل‌سازی داده)؛ خالی = بدون تغییر.
            TextInput::make('national_code')->label('کد ملی')
                ->placeholder(fn (?Model $record) => filled($record?->national_code_encrypted) ? 'ثبت شده — برای تغییر وارد کنید' : null)
                ->afterStateHydrated(fn (TextInput $component) => $component->state(null))
                ->dehydrated(fn (?string $state) => filled($state))
                ->dehydrateStateUsing(fn (string $state) => PhoneNumber::toEnglishDigits(trim($state)))
                ->rules([
                    fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        $code = PhoneNumber::toEnglishDigits(trim((string) $value));
                        if ($code === '') {
                            return;
                        }
                        if (! NationalCode::isValid($code)) {
                            $fail('کد ملی معتبر نیست.');

                            return;
                        }
                        $taken = Patient::where('national_code_hash', Patient::hashNationalCode($code))
                            ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                            ->exists();
                        if ($taken) {
                            $fail('این کد ملی قابل استفاده نیست.');
                        }
                    },
                ])
                ->extraInputAttributes(['dir' => 'ltr']),
            Select::make('gender')->label('جنسیت')->options(['male' => 'مرد', 'female' => 'زن']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('first_name')->label('نام')->searchable(),
                TextColumn::make('last_name')->label('نام خانوادگی')->searchable(),
                TextColumn::make('phone')->label('موبایل')->searchable(),
                IconColumn::make('has_account')->label('حساب اپ')
                    ->state(fn (Patient $record) => $record->user_id !== null)->boolean(),
            ])
            ->recordActions([EditAction::make()]);
        // حذف عمداً وجود ندارد (داده‌ی درمانی).
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPatients::route('/'),
            'create' => CreatePatient::route('/create'),
            'edit' => EditPatient::route('/{record}/edit'),
        ];
    }
}
