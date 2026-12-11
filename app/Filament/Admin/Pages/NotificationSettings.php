<?php

namespace App\Filament\Admin\Pages;

use App\Support\NotificationSettings as Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;

/** @property-read Schema $form */
class NotificationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'اعلان‌های پیامکی';

    protected static ?string $title = 'تنظیمات پیامک نوبت';

    protected static ?string $slug = 'notification-settings';

    /** @var array<string,mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function mount(): void
    {
        $this->form->fill([
            'reminder_enabled' => Settings::reminderEnabled(),
            'reminder_minutes' => Settings::reminderMinutes(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Toggle::make('reminder_enabled')
                    ->label('ارسال پیامک یادآوری نوبت')
                    ->helperText('پیامک «ثبت» و «لغو» همیشه ارسال می‌شود؛ این گزینه فقط یادآوری را کنترل می‌کند.'),
                TextInput::make('reminder_minutes')
                    ->label('زمان یادآوری قبل از نوبت')
                    ->numeric()
                    ->integer()
                    ->required()
                    ->minValue(Settings::MIN_MINUTES)
                    ->maxValue(Settings::MAX_MINUTES)
                    ->suffix('دقیقه')
                    ->helperText('۱۲۰ = ۲ ساعت قبل، ۱۴۴۰ = ۲۴ ساعت قبل. نوبتی که داخل همین بازه رزرو شود پیامک «ثبت» می‌گیرد و یادآوری جدا ندارد.'),
            ])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('ذخیره')->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Settings::save((bool) $data['reminder_enabled'], (int) $data['reminder_minutes']);

        Notification::make()->success()->title('ذخیره شد')->send();
    }
}
