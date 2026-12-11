<?php

namespace Tests\Feature\Instance;

use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhp;
use Tests\TestCase;

/**
 * In WAL mode, a DEFERRED transaction that reads and then writes cannot get
 * the write lock when another connection committed after the read. SQLite
 * then returns SQLITE_BUSY at once and ignores the busy timeout. The Rust
 * worker, the queue worker and the scheduler write all the time, so the
 * app starts each SQLite transaction with BEGIN IMMEDIATE.
 *
 * Laravel uses the transaction mode only on PHP 8.4 or later. On PHP 8.3 it
 * starts a DEFERRED transaction. The Docker image and CI use PHP 8.4.
 */
class SqliteTransactionModeTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'rustybar-lock-').'.sqlite';
        touch($this->file);

        config(['database.connections.lock_test' => [
            ...config('database.connections.sqlite'),
            'database' => $this->file,
        ]]);

        DB::connection('lock_test')->statement('create table t (id integer primary key, v text)');
    }

    protected function tearDown(): void
    {
        DB::purge('lock_test');
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($this->file.$suffix);
        }

        parent::tearDown();
    }

    public function test_the_sqlite_connection_starts_immediate_transactions(): void
    {
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));
    }

    #[RequiresPhp('>=8.4.0')]
    public function test_a_read_then_write_transaction_survives_a_write_of_another_connection(): void
    {
        $other = new PDO('sqlite:'.$this->file);
        $other->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $other->exec('PRAGMA busy_timeout = 50');
        $otherWrote = true;

        DB::connection('lock_test')->transaction(function ($db) use ($other, &$otherWrote): void {
            $db->table('t')->count();

            // Another process writes between the read and the write. With
            // IMMEDIATE, this transaction holds the write lock, so the
            // other writer waits. With DEFERRED, the other write commits and
            // the insert below fails with "database is locked".
            try {
                $other->exec("insert into t (v) values ('other')");
            } catch (\PDOException) {
                $otherWrote = false;
            }

            $db->table('t')->insert(['v' => 'app']);
        });

        $this->assertFalse($otherWrote);
        $this->assertSame(1, DB::connection('lock_test')->table('t')->where('v', 'app')->count());
    }
}
