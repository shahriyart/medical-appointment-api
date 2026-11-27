<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\ConcurrencyTestCase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->in('Feature');

// داده باید commit شود تا پروسه‌های دیگر ببینند؛ پس Truncation به‌جای RefreshDatabase
pest()->extend(ConcurrencyTestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});
