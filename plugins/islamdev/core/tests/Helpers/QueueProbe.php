<?php

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use IslamDev\Core\Tenancy\Models\Tenant;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Tests\Support\QueueProbeJob;

final class QueueProbe
{
    // Store this test run's unique identifier.
    public readonly string $run;

    // Map Laravel queue connection names to actual queue names.
    //
    // Example:
    // [
    //     'central' => 'step11_a1b2c3d4e5f6_central',
    //     'tenant'  => 'step11_a1b2c3d4e5f6_tenant',
    // ]
    //
    // A connection is configured in config/queue.php.
    // A queue is the named list of jobs consumed through that connection.
    /** @var array<string, string> */
    public array $queues;

    /** @param array<Tenant> $tenants */
    public function __construct(private array $tenants, bool $defaultQueues = false)
    {
        require base_path('tests/bootstrap.php');
        $this->run = 'step11_'.bin2hex(random_bytes(6));
        $this->queues = [
            'central' => $defaultQueues ? 'platform' : $this->run.'_central',
            'tenant' => $defaultQueues ? 'tenants' : $this->run.'_tenant',
        ];
        foreach ($this->queues as $connection => $queue) {
            // Require the queue to contain no existing jobs.
            //
            // Queue::connection() selects the Laravel queue connection.
            // size() checks the selected Redis queue's job count.
            //
            // This is especially important for default queues: the test
            // must not start by adopting unrelated pending work.
            Assert::assertSame(0, Queue::connection($connection)->size($queue), 'Queue must be empty before this test.');
        }
        foreach ([null, ...$tenants] as $tenant) {
            ProvisioningProbe::connect($tenant)->exec('CREATE TABLE "'.$this->run.'" (id integer PRIMARY KEY, marker text, database_name text, attempts integer, worker text)');
            $this->within($tenant, function () use ($tenant): void {
                $marker = $tenant?->id ?? 'central';
                Cache::put($this->run, $marker, 1800);
                Storage::disk('local')->put($this->run.'/seed.txt', $marker);
            });
        }
    }

    public function within(?Tenant $tenant, callable $callback): mixed
    {
        tenancy()->end();
        try {
            if ($tenant !== null) {
                tenancy()->initialize($tenant);
            }

            return $callback();
        } finally {
            tenancy()->end();
        }
    }

    // Dispatch one verification job.
    //
    // $tenant specifies the context active during dispatch.
    // $connection selects "central" or "tenant".
    // $record identifies the verification row.
    // $failure selects normal execution, "once", or "always" failure.
    public function dispatch(?Tenant $tenant, string $connection, int $record, string $failure = ''): void
    {
        $this->within($tenant, function () use ($tenant, $connection, $record, $failure): void {
            Bus::dispatch((new QueueProbeJob($this->run, $record, $connection === 'central' ? null : $tenant?->id, $failure))
                ->onConnection($connection)->onQueue($this->queues[$connection]));
        });
    }

    // Return decoded payloads currently waiting in the selected ready queue.
    //
    // This reads the normal pending Redis list. It does not include the
    // separate delayed or reserved collections.
    /** @return array<array<string, mixed>> */
    public function payloads(string $connection): array
    {
        return array_map(
            fn (string $payload): array => json_decode($payload, true, flags: JSON_THROW_ON_ERROR),
            Redis::connection('queue')->lrange('queues:'.$this->queues[$connection], 0, -1),
        );
    }

    // Run a separate worker process and inspect its attempt observations.
    //
    // $attempts is the total number of attempts expected across all jobs.
    // For example, one retrying job can contribute two attempts.
    //
    // $tries is the maximum attempts allowed per job by the worker.
    /** @return array<array<string, mixed>> */
    public function work(string $connection, int $attempts, int $tries = 3, string $environment = 'testing'): array
    {
        Assert::assertContains($environment, ['testing', 'local']);
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
        //
        // The command is passed as separate arguments rather than a shell
        // command string.
        //
        // base_path() sets its working directory to the Laravel project.
        // timeout: 90 limits the process's total running time to 90 seconds.
        $process = new Process([
            PHP_BINARY,
            'plugins/islamdev/core/tests/Helpers/queue-worker.php',
            $connection,
            $this->queues[$connection],
            $this->run,
            (string) $attempts,
            (string) $tries,
            $environment,
        ], base_path(), timeout: 90);
        $process->run();
        Assert::assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        Assert::assertFileExists($journal);
        $rows = array_map(fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR), file($journal, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        Assert::assertCount($attempts, $rows, 'Worker did not process every expected attempt.');
        foreach ($rows as $row) {
            Assert::assertTrue($row['restored'], json_encode($row));
        }
        Assert::assertCount(1, array_unique(array_column($rows, 'pid')), 'Expected one reused worker process.');

        return $rows;
    }

    // Read verification records from a specific database.
    // Passing null reads the central database.
    /** @return array<array<string, mixed>> */
    public function rows(?Tenant $tenant = null): array
    {
        return ProvisioningProbe::connect($tenant)->query('SELECT * FROM "'.$this->run.'" ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }

    // Find failed-job records belonging to this test run.
    public function failed(): Collection
    {
        return DB::connection('central')->table('failed_jobs')
            ->whereIn('queue', array_values($this->queues))->where('payload', 'like', '%'.$this->run.'%')->get();
    }

    // Repeatedly check a condition until it succeeds or the timeout expires.
    //
    // This is useful when a separate worker/container is still processing.
    public static function waitUntil(callable $condition, string $message, int $seconds = 90): void
    {
        $deadline = microtime(true) + $seconds;
        do {
            clearstatcache();
            if ($condition()) {
                return;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);
        Assert::fail($message);
    }

    // Remove the queue probe's resources after the test.
    //
    // Tests should call this from a finally block so it also runs
    // when an assertion or worker operation fails.
    public function cleanup(): void
    {
        tenancy()->end();
        foreach ($this->queues as $connection => $queue) {
            Queue::connection($connection)->clear($queue);
        }
        DB::connection('central')->table('failed_jobs')->whereIn('uuid', $this->failed()->pluck('uuid'))->delete();
        foreach ([null, ...$this->tenants] as $tenant) {
            $this->within($tenant, function (): void {
                Cache::forget($this->run);
                Storage::disk('local')->deleteDirectory($this->run);
            });
            ProvisioningProbe::connect($tenant)->exec('DROP TABLE IF EXISTS "'.$this->run.'"');
        }
        $journal = '/work/'.$this->run.'.jsonl';
        if (is_file($journal)) {
            unlink($journal);
        }
    }
}
