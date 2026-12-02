<?php

namespace App\Filament\Admin\Resources\Users;

use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Rules\NormalizedPhone;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $modelLabel = 'کاربر کادر';

    protected static ?string $pluralModelLabel = 'کادر (ادمین، منشی، پزشک)';

    protected const ROLES = ['admin' => 'ادمین', 'secretary' => 'منشی', 'doctor' => 'پزشک'];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('role', array_keys(self::ROLES));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('نام')->required()->maxLength(255),
            TextInput::make('phone')->label('موبایل')->required()
                ->rules([new NormalizedPhone])
                ->unique(ignoreRecord: true)
                ->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('email')->label('ایمیل (برای ورود به پنل)')->email()
                ->unique(ignoreRecord: true)
                ->required(fn (Get $get) => in_array($get('role'), ['admin', 'secretary'])),
            Select::make('role')->label('نقش')->options(self::ROLES)->required()->live()
                // ادمین نمی‌تواند نقش خودش را عوض کند (جلوگیری از قفل شدن پنل)
                ->disabled(fn (?Model $record) => $record?->is(auth()->user())),
            TextInput::make('password')->label('رمز عبور')->password()->revealable()
                ->minLength(12)
                ->dehydrated(fn (?string $state) => filled($state))
                ->required(fn (Get $get, string $operation) => $operation === 'create'
                    && in_array($get('role'), ['admin', 'secretary']))
                ->helperText('پزشک با OTP وارد اپ می‌شود و رمز لازم ندارد. هنگام ویرایش خالی بگذارید تا تغییر نکند.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('نام')->searchable(),
                TextColumn::make('phone')->label('موبایل')->searchable(),
                TextColumn::make('role')->label('نقش')->badge()
                    ->formatStateUsing(fn (string $state) => self::ROLES[$state] ?? $state),
            ])
            ->recordActions([EditAction::make()]);
        // حذف عمداً وجود ندارد: حذف کاربر روی نوبت‌ها و پرونده‌ها اثر می‌گذارد.
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
