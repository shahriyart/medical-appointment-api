<?php

namespace Tests;

use RuntimeException;

abstract class ConcurrencyTestCase extends TestCase
{
    /** پیش از اجرای traitها: این تست‌ها دیتابیس را پاک می‌کنند. */
    protected function setUpTraits()
    {
        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        if (! in_array($connection, ['mysql', 'mariadb'], true) || ! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "تست هم‌زمانی فقط روی دیتابیس MySQL با پسوند _test اجرا می‌شود (فعلی: {$connection}/{$database}). "
                .'دستور: vendor/bin/pest -c phpunit.concurrency.xml'
            );
        }

        return parent::setUpTraits();
    }
}
