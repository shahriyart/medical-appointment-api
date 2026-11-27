<?php

namespace App\Console\Commands;

use App\Services\Booking\BookingService;
use Illuminate\Console\Command;

class ReleaseExpiredHolds extends Command
{
    protected $signature = 'appointments:release-expired';

    protected $description = 'Cancel pending appointments whose hold has expired';

    public function handle(BookingService $booking): int
    {
        $this->info("Released {$booking->releaseExpired()} expired hold(s).");

        return self::SUCCESS;
    }
}
