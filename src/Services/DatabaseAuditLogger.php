<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use VimaTech\SecureFields\Contracts\AuditLogger;
use VimaTech\SecureFields\Models\SecureFieldAuditLog;

class DatabaseAuditLogger implements AuditLogger
{
    // Ten bindings per row: 500 per INSERT stays under the lowest limit a supported
    // database can have, 999 placeholders on SQLite builds older than 3.32.
    private const ROWS_PER_INSERT = 50;

    private const MAX_PENDING_ROWS = 1000;

    private bool $enabled;

    private string $driver;

    private string $channel;

    /**
     * (model:id:field) pairs already logged in this request or queue job. The
     * service provider clears it on termination and after each queue job, so
     * the boundary holds even where an instance outlives it.
     *
     * @var array<string, true>
     */
    private array $logged = [];

    /** @var array<int, array<string, mixed>> */
    private array $pending = [];

    public function __construct()
    {
        $this->enabled = (bool) config('secure-fields.audit.enabled', false);
        $this->driver = config()->string('secure-fields.audit.driver', 'log');
        $this->channel = config()->string('secure-fields.audit.log_channel', 'stack');
    }

    public function __destruct()
    {
        $this->flush();
    }

    public function logDecryption(Model $model, string $field, int|string|null $userId = null): void
    {
        if (! $this->enabled) {
            return;
        }

        /** @var int|string $modelKey */
        $modelKey = $model->getKey();
        $dedupKey = get_class($model).':'.$modelKey.':'.$field;

        if (isset($this->logged[$dedupKey])) {
            return;
        }

        $this->logged[$dedupKey] = true;

        $userId = $userId ?? Auth::id();

        if ($this->driver === 'database') {
            $now = now()->toDateTimeString();
            $this->pending[] = [
                'model_type' => get_class($model),
                'model_id' => $model->getKey(),
                'field' => $field,
                'user_id' => $userId,
                'action' => 'decrypt',
                'ip_address' => $this->resolveIpAddress(),
                'user_agent' => $this->resolveUserAgent(),
                'metadata' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($this->pending) >= self::MAX_PENDING_ROWS && ! $this->insideTransaction()) {
                $this->writePending();
            }
        } else {
            Log::channel($this->channel)->info('Secure field accessed', [
                'model' => get_class($model),
                'model_id' => $model->getKey(),
                'field' => $field,
                'user_id' => $userId,
                'action' => 'decrypt',
                'ip_address' => $this->resolveIpAddress(),
            ]);
        }
    }

    public function logRotation(string $model, int $recordsProcessed): void
    {
        if (! $this->enabled) {
            return;
        }

        if ($this->driver === 'database') {
            SecureFieldAuditLog::create([
                'model_type' => $model,
                'model_id' => null,
                'field' => '*',
                'user_id' => Auth::id(),
                'action' => 'key_rotation',
                'ip_address' => $this->resolveIpAddress(),
                'user_agent' => $this->resolveUserAgent(),
                'metadata' => ['records_processed' => $recordsProcessed],
            ]);
        } else {
            Log::channel($this->channel)->info('Key rotation completed', [
                'model' => $model,
                'records_processed' => $recordsProcessed,
                'ip_address' => $this->resolveIpAddress(),
            ]);
        }
    }

    /**
     * Writes the buffered rows and ends the request for this logger. Calling it
     * twice is a no-op: the buffer is taken before the insert, never after.
     */
    public function flush(): void
    {
        $this->logged = [];

        $this->writePending();
    }

    /**
     * Ends a queue job. A job run inline (sync driver) can end inside the
     * caller's transaction, and a rollback would take the audit rows with it:
     * they stay buffered until a write happens outside any transaction.
     */
    public function flushOutsideTransaction(): void
    {
        $this->logged = [];

        if ($this->pending !== [] && ! $this->insideTransaction()) {
            $this->writePending();
        }
    }

    private function insideTransaction(): bool
    {
        return (new SecureFieldAuditLog)->getConnection()->transactionLevel() > 0;
    }

    private function writePending(): void
    {
        $rows = $this->pending;
        $this->pending = [];

        $lost = 0;
        $failure = null;

        foreach (array_chunk($rows, self::ROWS_PER_INSERT) as $chunk) {
            try {
                SecureFieldAuditLog::insert($chunk);
            } catch (\Throwable $e) {
                $lost += count($chunk);
                $failure = $e;
            }
        }

        if ($failure !== null) {
            $this->reportFlushFailure($failure, $lost);
        }
    }

    private function reportFlushFailure(\Throwable $e, int $rows): void
    {
        $message = "secure-fields: audit log flush failed, {$rows} decryption events lost";

        try {
            Log::channel($this->channel)->error($message, ['exception' => $e->getMessage()]);
        } catch (\Throwable) {
            // __destruct can run after the log manager is gone; the loss must still be recorded
            error_log($message.': '.$e->getMessage());
        }
    }

    private function resolveIpAddress(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        try {
            return app('request')->ip();
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveUserAgent(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        try {
            return app('request')->userAgent();
        } catch (\Throwable) {
            return null;
        }
    }
}
