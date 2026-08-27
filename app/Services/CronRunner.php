<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use Throwable;

/**
 * Shared scaffolding for the cron workers.
 *
 * Provides:
 *  * a database advisory lock so a slow run cannot overlap the next tick
 *  * a cron_logs row per execution (start, finish, counters, summary)
 *  * exception isolation so one bad record does not abort the whole job
 *
 * Usage (cron/billing.php):
 *   CronRunner::run('billing', function (CronRunner $run) { ... });
 */
final class CronRunner
{
    private Database $db;

    private string $job;

    private int $logId = 0;

    private int $processed = 0;

    private int $failed = 0;

    /** @var list<string> */
    private array $messages = [];

    private float $startedAt;

    private function __construct(string $job, ?Database $db = null)
    {
        $this->job       = $job;
        $this->db        = $db ?? Database::instance();
        $this->startedAt = microtime(true);
    }

    /**
     * Runs $callback under a lock. Returns the process exit code (0 = fine).
     *
     * @param callable(CronRunner):void $callback
     */
    public static function run(string $job, callable $callback, int $lockMinutes = 30, string $triggeredBy = 'cli'): int
    {
        $runner = new self($job);

        if (!$runner->acquireLock($lockMinutes)) {
            $runner->output(sprintf('[%s] already running elsewhere; skipping this tick.', $job));
            $runner->logSkipped($triggeredBy);

            return 0;
        }

        $runner->logStart($triggeredBy);

        $exitCode = 0;
        try {
            $callback($runner);
        } catch (Throwable $e) {
            $runner->failed++;
            $runner->note('Fatal: ' . $e->getMessage());
            Logger::critical('Cron job crashed', ['job' => $job, 'error' => $e->getMessage(), 'file' => $e->getFile()]);
            $exitCode = 1;
        } finally {
            $runner->logFinish();
            $runner->releaseLock();
        }

        return $exitCode;
    }

    /**
     * Merges the result of a service call into the run counters.
     *
     * @param array{processed?:int,failed?:int,messages?:list<string>,sent?:int,succeeded?:int} $result
     */
    public function absorb(array $result, string $label = ''): void
    {
        $this->processed += (int) ($result['processed'] ?? $result['sent'] ?? $result['succeeded'] ?? 0);
        $this->failed    += (int) ($result['failed'] ?? 0);

        foreach ((array) ($result['messages'] ?? []) as $message) {
            $this->note(($label !== '' ? $label . ': ' : '') . (string) $message);
        }
    }

    public function note(string $message): void
    {
        $this->messages[] = $message;
        $this->output('  - ' . $message);
    }

    public function count(int $processed = 1, int $failed = 0): void
    {
        $this->processed += $processed;
        $this->failed    += $failed;
    }

    public function output(string $line): void
    {
        if (PHP_SAPI === 'cli') {
            fwrite(STDOUT, $line . PHP_EOL);
        }
    }

    /** @return list<string> */
    public function messages(): array
    {
        return $this->messages;
    }

    public function processedCount(): int
    {
        return $this->processed;
    }

    public function failedCount(): int
    {
        return $this->failed;
    }

    // -----------------------------------------------------------------------
    // Locking
    // -----------------------------------------------------------------------

    private function acquireLock(int $minutes): bool
    {
        $owner = gethostname() . ':' . getmypid();

        try {
            // Clear any lock whose owner died before releasing it.
            $this->db->query('DELETE FROM cron_locks WHERE name = ? AND expires_at < UTC_TIMESTAMP()', [$this->job]);

            $this->db->query(
                'INSERT INTO cron_locks (name, locked_by, locked_at, expires_at)
                 VALUES (?, ?, UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE))',
                [$this->job, substr($owner, 0, 60), $minutes]
            );

            return true;
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                return false; // someone else holds the lock
            }
            Logger::error('Cron lock error', ['job' => $this->job, 'error' => $e->getMessage()]);

            // A locking failure must not silently stop billing forever.
            return true;
        }
    }

    private function releaseLock(): void
    {
        try {
            $this->db->delete('cron_locks', 'name = ?', [$this->job]);
        } catch (Throwable $e) {
            Logger::error('Cron lock release failed', ['job' => $this->job, 'error' => $e->getMessage()]);
        }
    }

    // -----------------------------------------------------------------------
    // Logging
    // -----------------------------------------------------------------------

    private function logStart(string $triggeredBy): void
    {
        try {
            $this->logId = $this->db->insert('cron_logs', [
                'job'          => $this->job,
                'status'       => 'running',
                'started_at'   => gmdate('Y-m-d H:i:s'),
                'triggered_by' => substr($triggeredBy, 0, 40),
            ]);
        } catch (Throwable $e) {
            Logger::error('Cron log start failed', ['job' => $this->job, 'error' => $e->getMessage()]);
        }

        $this->output(sprintf('[%s] started %s UTC', $this->job, gmdate('Y-m-d H:i:s')));
    }

    private function logSkipped(string $triggeredBy): void
    {
        try {
            $this->db->insert('cron_logs', [
                'job'          => $this->job,
                'status'       => 'skipped',
                'started_at'   => gmdate('Y-m-d H:i:s'),
                'finished_at'  => gmdate('Y-m-d H:i:s'),
                'duration_ms'  => 0,
                'summary'      => 'Another run holds the lock.',
                'triggered_by' => substr($triggeredBy, 0, 40),
            ]);
        } catch (Throwable $e) {
            Logger::error('Cron log skip failed', ['job' => $this->job, 'error' => $e->getMessage()]);
        }
    }

    private function logFinish(): void
    {
        $duration = (int) round((microtime(true) - $this->startedAt) * 1000);
        $status   = $this->failed === 0 ? 'success' : ($this->processed > 0 ? 'partial' : 'failed');
        $summary  = $this->messages === []
            ? 'Nothing to do.'
            : substr(implode("\n", $this->messages), 0, 60000);

        if ($this->logId > 0) {
            try {
                $this->db->update(
                    'cron_logs',
                    [
                        'status'      => $status,
                        'finished_at' => gmdate('Y-m-d H:i:s'),
                        'duration_ms' => $duration,
                        'processed'   => $this->processed,
                        'failed'      => $this->failed,
                        'summary'     => $summary,
                    ],
                    'id = :lid',
                    ['lid' => $this->logId]
                );
            } catch (Throwable $e) {
                Logger::error('Cron log finish failed', ['job' => $this->job, 'error' => $e->getMessage()]);
            }
        }

        $this->output(sprintf(
            '[%s] finished in %dms - status=%s processed=%d failed=%d',
            $this->job,
            $duration,
            $status,
            $this->processed,
            $this->failed
        ));
    }
}
