<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** تنظیمات ساده‌ی key/value که از پنل ادمین عوض می‌شوند. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function read(string $key): ?string
    {
        return static::query()->whereKey($key)->value('value');
    }

    public static function write(string $key, string|int|bool $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => (string) (is_bool($value) ? (int) $value : $value)]);
    }
}
