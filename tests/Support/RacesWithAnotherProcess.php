<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Two real connections and two processes, to see who waits for whom (PostgreSQL only: SQLite has no row locks).
 * What both must see is committed by the second connection, which deletes it at the end. The test's own
 * connection stays in its usual transaction.
 * Load it with require_once: only src/ is autoloaded.
 */
trait RacesWithAnotherProcess
{
    private string $secondConnection = 'memberships_race';

    private function openSecondConnection(): void
    {
        config(["database.connections.{$this->secondConnection}" => config('database.connections.'.config('database.default'))]);
    }

    /**
     * @param  Closure(Connection): mixed  $cleanUp
     */
    private function closeSecondConnection(Closure $cleanUp): void
    {
        $second = $this->second();

        while ($second->transactionLevel() > 0) {
            $second->rollBack();
        }

        $cleanUp($second);
        DB::purge($this->secondConnection);
    }

    private function second(): Connection
    {
        return DB::connection($this->secondConnection);
    }

    /**
     * Runs something while another process has a transaction open, which it commits once it sees somebody waiting
     * for it. A process of its own, since the call that waits stops this one.
     *
     * @template TResult
     *
     * @param  Closure(Connection): mixed  $inTheOther  what the other one does before committing
     * @param  Closure(): TResult  $here
     * @return TResult
     */
    private function whileAnother(Closure $inTheOther, Closure $here): mixed
    {
        $this->assertTrue(function_exists('pcntl_fork') && function_exists('posix_kill'), 'Two processes need pcntl and posix');
        $pipes = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertIsArray($pipes);
        [$mine, $theirs] = $pipes;
        $child = pcntl_fork();
        $this->assertNotSame(-1, $child);

        if ($child === 0) {
            $this->holdUntilSomebodyWaits($inTheOther, $theirs);
        }

        fclose($theirs);
        stream_set_timeout($mine, 20);

        try {
            $this->assertSame("holding\n", fgets($mine));
            $result = $here();
            $this->assertSame("waited\n", fgets($mine), 'Nobody waited for it');

            return $result;
        } finally {
            posix_kill($child, SIGKILL);
            pcntl_waitpid($child, $status);
        }
    }

    /**
     * In the other process, which never ends by itself: it would close this one's connections.
     *
     * @param  Closure(Connection): mixed  $do
     * @param  resource  $pipe
     */
    private function holdUntilSomebodyWaits(Closure $do, $pipe): never
    {
        try {
            $name = $this->secondConnection.'_child';
            config(["database.connections.{$name}" => config('database.connections.'.$this->secondConnection)]);
            $other = DB::connection($name);
            $other->beginTransaction();
            $do($other);
            fwrite($pipe, "holding\n");
            $waiting = false;

            for ($attempt = 0; $attempt < 100 && ! $waiting; $attempt++) {
                usleep(50_000);
                $waiting = (bool) $other->scalar('select exists(select 1 from pg_stat_activity where pg_backend_pid() = any(pg_blocking_pids(pid)))');
            }

            $other->commit();
            fwrite($pipe, $waiting ? "waited\n" : "nobody\n");
        } catch (Throwable $exception) {
            fwrite($pipe, $exception::class."\n");
        }

        while (true) {
            sleep(1);
        }
    }
}
