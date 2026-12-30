<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Infrastructure\Console\MachineFactory;

final class MachineFactoryTest extends TestCase
{
    #[Test]
    public function it_creates_the_database_directory_when_missing(): void
    {
        $root = sys_get_temp_dir() . '/vending-' . uniqid('', true);
        $path = $root . '/nested/vending.sqlite';
        self::assertDirectoryDoesNotExist($root);

        try {
            // A fresh clone pointing --db at a not-yet-existing directory must just work.
            $first = MachineFactory::create($path);
            $first->process('0.25');

            self::assertFileExists($path);

            // A new process on the same file sees the persisted state.
            $status = MachineFactory::create($path)->process('STATUS')->output();
            self::assertSame('Inserted: 0.25', $status[0]);
        } finally {
            @unlink($path);
            @rmdir($root . '/nested');
            @rmdir($root);
        }
    }
}
