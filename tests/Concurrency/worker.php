<?php

// یک پروسه‌ی مستقل با اتصال دیتابیس خودش: یک بار hold را صدا می‌زند.
// اجرا فقط توسط BookingConcurrencyTest.

use App\Exceptions\BookingException;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || ! str_ends_with((string) DB::connection()->getDatabaseName(), '_test')) {
    fwrite(STDERR, 'worker فقط روی دیتابیس تست اجرا می‌شود.');
    exit(1);
}

[, $doctorId, $patientId, $startIso, $key] = $argv;

DB::connection()->getPdo(); // اتصال پیش از اعلام آمادگی
echo "READY\n";

try {
    $appointment = $app->make(BookingService::class)
        ->hold((int) $doctorId, (int) $patientId, CarbonImmutable::parse($startIso), $key);
    $result = ['code' => 'OK', 'id' => $appointment->id];
} catch (BookingException $e) {
    $result = ['code' => $e->errorCode];
} catch (Throwable $e) {
    $result = ['code' => 'CRASH', 'error' => $e->getMessage()];
}

echo 'RESULT '.json_encode($result)."\n";
