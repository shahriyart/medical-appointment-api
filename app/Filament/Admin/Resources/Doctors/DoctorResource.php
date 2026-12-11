<?php

namespace App\Filament\Admin\Resources\Doctors;

use App\Filament\Admin\Resources\Doctors\Pages\CreateDoctor;
use App\Filament\Admin\Resources\Doctors\Pages\EditDoctor;
use App\Filament\Admin\Resources\Doctors\Pages\ListDoctors;
use App\Filament\Admin\Resources\Doctors\RelationManagers\SchedulesRelationManager;
use App\Filament\Admin\Resources\Doctors\RelationManagers\ExceptionsRelationManager;
use App\Models\Doctor;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DoctorResource extends Resource
{
    protected static ?string $model = Doctor::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $modelLabel = 'پزشک';

    protected static ?string $pluralModelLabel = 'پزشکان';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('user_id')->label('کاربر پزشک')
                ->relationship('user', 'name', fn ($query) => $query->where('role', 'doctor'))
                ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->name} — {$record->phone}")
                ->searchable(['name', 'phone'])->preload()
                ->required()->unique(ignoreRecord: true)
                ->helperText('اول در بخش «کادر» کاربر را با نقش پزشک بسازید.'),
            TextInput::make('specialty')->label('تخصص')->required()->maxLength(100),
            TextInput::make('medical_license_no')->label('شماره نظام پزشکی')
                ->maxLength(30)->unique(ignoreRecord: true),
            TextInput::make('clinic_name')->label('نام مطب')->maxLength(255),
            TextInput::make('clinic_address')->label('آدرس مطب')->maxLength(255),
            TextInput::make('consultation_fee')->label('ویزیت')->numeric()->minValue(0)->suffix('ریال'),
            FileUpload::make('photo_path')->label('عکس پزشک')
                ->disk('doctor_photos')->visibility('public')
                ->image()->avatar()->imageEditor()
                ->imageCropAspectRatio('1:1')->imageResizeTargetWidth('512')->imageResizeTargetHeight('512')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(2048)
                ->helperText('JPG، PNG یا WebP؛ حداکثر ۲ مگابایت. تصویر مربع و ۵۱۲ پیکسل ذخیره می‌شود.'),
            Textarea::make('bio')->label('درباره‌ی پزشک')->columnSpanFull(),
            Toggle::make('is_active')->label('فعال')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo_path')->label('عکس')->disk('doctor_photos')->circular(),
                TextColumn::make('user.name')->label('نام')->searchable(),
                TextColumn::make('specialty')->label('تخصص')->searchable(),
                TextColumn::make('consultation_fee')->label('ویزیت (ریال)')->numeric(),
                IconColumn::make('is_active')->label('فعال')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
        // حذف عمداً وجود ندارد؛ برای توقف نوبت‌گیری «فعال» را خاموش کنید.
    }

    public static function getRelations(): array
    {
        return [SchedulesRelationManager::class, ExceptionsRelationManager::class]; 
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDoctors::route('/'),
            'create' => CreateDoctor::route('/create'),
            'edit' => EditDoctor::route('/{record}/edit'),
        ];
    }
}
