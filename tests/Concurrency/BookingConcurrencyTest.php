<?php

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\BookingFixtures;

/**
 * مسابقه‌ی واقعی: تست یک ردیف را قفل می‌کند، پروسه‌ها را بالا می‌آورد تا همه پشت قفل
 * صف بکشند و سپس قفل را رها می‌کند تا همه هم‌زمان رقابت کنند.
 *
 * @param  Closure  $lock  قفلی که مثل مانع شروع عمل می‌کند
 * @param  list<array{0:int,1:int,2:string,3:string}>  $jobs  [doctorId, patientId, startIso, key]
 * @return list<array{code:string, id?:int}>
 */
function raceHolds(Closure $lock, array $jobs): array
{
    $connection = config('database.default');
    $db = config("database.connections.{$connection}");

    $env = [
        'APP_ENV' => 'testing',
        'CACHE_STORE' => 'array',
        'DB_CONNECTION' => $connection,
        'DB_HOST' => (string) $db['host'],
        'DB_PORT' => (string) $db['port'],
        'DB_DATABASE' => (string) $db['database'],
        'DB_USERNAME' => (string) $db['username'],
        'DB_PASSWORD' => (string) $db['password'],
    ];

    $processes = [];

    DB::beginTransaction();

    try {
        $lock();

        foreach ($jobs as $job) {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Concurrency/worker.php'), ...array_map('strval', $job)],
                base_path(),
                $env,
                null,
                60,
            );
            $process->start();
            $processes[] = $process;
        }

        $deadline = microtime(true) + 30;

        foreach ($processes as $process) {
            while (! str_contains($process->getOutput(), 'READY')) {
                if (! $process->isRunning() || microtime(true) > $deadline) {
                    throw new RuntimeException('worker آماده نشد: '.$process->getOutput().$process->getErrorOutput());
                }
                usleep(20_000);
            }
        }

        usleep(1_000_000); // همه به SELECT ... FOR UPDATE برسند

        foreach ($processes as $process) {
            // اگر پروسه‌ای تمام شده باشد یعنی قفل جلوی آن را نگرفته است
            expect($process->isRunning())->toBeTrue($process->getOutput());
        }
    } finally {
        DB::commit(); // شلیک شروع
    }

    return array_map(function (Process $process) {
        $process->wait();

        if (! preg_match('/^RESULT (.+)$/m', $process->getOutput(), $m)) {
            throw new RuntimeException($process->getOutput().$process->getErrorOutput());
        }

        return json_decode($m[1], true);
    }, $processes);
}

function raceCodes(array $results): array
{
    $codes = array_count_values(array_column($results, 'code'));
    ksort($codes);

    return $codes;
}

function lockDoctor(Doctor $doctor): Closure
{
    return fn () => Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();
}

function lockPatient(Patient $patient): Closure
{
    return fn () => Patient::query()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
}

it('lets only one of many patients take the same slot', function () {
    $doctor = BookingFixtures::doctor();
    $start = BookingFixtures::startUtc('09:00')->toIso8601String();

    $jobs = collect(range(1, 8))
        ->map(fn (int $i) => [$doctor->id, BookingFixtures::patient()->id, $start, "race-slot-{$i}"])
        ->all();

    $results = raceHolds(lockDoctor($doctor), $jobs);

    expect(raceCodes($results))->toBe(['OK' => 1, 'SLOT_ALREADY_TAKEN' => 7])
        ->and(Appointment::count())->toBe(1);
});

it('does not let one patient book overlapping slots with different doctors', function () {
    $patient = BookingFixtures::patient();
    $start = BookingFixtures::startUtc('09:00')->toIso8601String();

    $jobs = collect(range(1, 5))
        ->map(fn (int $i) => [BookingFixtures::doctor()->id, $patient->id, $start, "race-overlap-{$i}"])
        ->all();

    $results = raceHolds(lockPatient($patient), $jobs);

    expect(raceCodes($results))->toBe(['OK' => 1, 'PATIENT_OVERLAP' => 4])
        ->and(Appointment::count())->toBe(1);
});

it('does not let one patient exceed the active limit in parallel', function () {
    // workerها config/booking.php را می‌خوانند؛ این تست مقدار 3 را فرض می‌کند
    $patient = BookingFixtures::patient();

    $jobs = collect(['09:00', '10:00', '11:00', '12:00', '13:00', '14:00'])
        ->map(fn (string $t, int $i) => [
            BookingFixtures::doctor()->id,
            $patient->id,
            BookingFixtures::startUtc($t)->toIso8601String(),
            "race-limit-{$i}",
        ])
        ->all();

    $results = raceHolds(lockPatient($patient), $jobs);

    expect(raceCodes($results))->toBe(['OK' => 3, 'PATIENT_LIMIT_REACHED' => 3])
        ->and(Appointment::count())->toBe(3);
});

it('creates one appointment for parallel retries with the same Idempotency-Key', function () {
    $doctor = BookingFixtures::doctor();
    $patient = BookingFixtures::patient();
    $job = [$doctor->id, $patient->id, BookingFixtures::startUtc('09:00')->toIso8601String(), 'race-same-key'];

    $results = raceHolds(lockDoctor($doctor), array_fill(0, 5, $job));

    expect(raceCodes($results))->toBe(['OK' => 5])
        ->and(array_unique(array_column($results, 'id')))->toHaveCount(1)
        ->and(Appointment::count())->toBe(1);
});
