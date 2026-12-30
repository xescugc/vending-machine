<?php

declare(strict_types=1);

namespace VendingMachine\Tests\E2e;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use VendingMachine\Infrastructure\Console\VendingReplCommand;

/**
 * Drives the real Symfony command against the SQLite adapter (via --db) across two separate
 * runs, proving state survives a process restart through the whole transport → use case →
 * SQLite stack — the one path the in-memory E2e examples cannot exercise.
 */
final class SqlitePersistenceTest extends TestCase
{
    #[Test]
    public function state_survives_a_restart_with_the_sqlite_store(): void
    {
        $db = sys_get_temp_dir() . '/vending-e2e-' . uniqid('', true) . '/vending.sqlite';

        try {
            // First run: insert coins, buy, and leave change in the bank — then the process ends.
            $first = $this->runWithDb("1, 0.25, 0.25, GET-SODA\n0.25\n", $db);
            self::assertStringContainsString('SODA', $first);

            // Second run (a fresh process on the same file): the 0.25 from before is still held,
            // and the soda slot is one lighter — i.e. items, bank and escrow all persisted.
            $second = $this->runWithDb("STATUS\n", $db);
            self::assertStringContainsString('Inserted: 0.25', $second);
            self::assertMatchesRegularExpression('/SODA\s+1\.50\s+4 in stock/', $second);
        } finally {
            @unlink($db);
            @rmdir(dirname($db));
        }
    }

    private function runWithDb(string $script, string $db): string
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $script);
        rewind($stream);

        $tester = new CommandTester(new VendingReplCommand($stream));
        $tester->execute(['--db' => $db]);

        return $tester->getDisplay();
    }
}
