<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Crypt;

class Patient extends Model
{
    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'national_code',
        'phone',
        'birth_date',
        'gender',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    protected $hidden = ['national_code_encrypted', 'national_code_hash'];

    protected function nationalCode(): Attribute
    {
        return Attribute::make(
            get: fn ($v, array $a) => ($a['national_code_encrypted'] ?? null)
                ? Crypt::decryptString($a['national_code_encrypted']) : null,
            set: fn (?string $v) => [
                'national_code_encrypted' => $v === null ? null : Crypt::encryptString($v),
                'national_code_hash' => $v === null ? null : self::hashNationalCode($v),
            ],
        );
    }

    public static function hashNationalCode(string $code): string
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
