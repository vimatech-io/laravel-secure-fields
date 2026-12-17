<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use VimaTech\SecureFields\Contracts\AuditLogger;
use VimaTech\SecureFields\Tests\Fixtures\NoopJob;
use VimaTech\SecureFields\Tests\Fixtures\TestUser;

beforeEach(function () {
    $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

    config()->set('secure-fields.audit.enabled', true);
    config()->set('secure-fields.audit.driver', 'database');
    config()->set('secure-fields.audit.log_channel', 'audit-test');
});

test('a failed audit flush is reported on the configured channel', function () {
    $user = TestUser::create(['email' => 'audit@example.com']);

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')
        ->once()
        ->withArgs(fn ($message) => str_contains((string) $message, 'audit log flush failed'));

    Log::shouldReceive('channel')->with('audit-test')->andReturn($logger);

    // the audit table is deliberately not migrated here, so the insert fails
    TestUser::find($user->id)->email;

    app()->terminate();
});

test('audit rows reach the table when it exists', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    $user = TestUser::create(['email' => 'audit@example.com']);
    TestUser::find($user->id)->email;

    expect(DB::table('secure_field_audit_logs')->count())->toBe(0);

    app()->terminate();

    $row = DB::table('secure_field_audit_logs')->first();

    expect($row)->not->toBeNull()
        ->and($row->field)->toBe('email')
        ->and($row->action)->toBe('decrypt');
});

function recordDecryptions(int $count): void
{
    $logger = app(AuditLogger::class);

    for ($id = 1; $id <= $count; $id++) {
        $logger->logDecryption((new TestUser)->forceFill(['id' => $id]), 'email');
    }
}

test('no audit INSERT binds more placeholders than the smallest supported limit', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    $bindings = [];
    DB::listen(function ($query) use (&$bindings) {
        if (str_starts_with(strtolower($query->sql), 'insert') && str_contains($query->sql, 'secure_field_audit_logs')) {
            $bindings[] = count($query->bindings);
        }
    });

    recordDecryptions(1000);
    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1000)
        ->and(max($bindings))->toBeLessThanOrEqual(999);
});

test('a failed insert loses only its own batch and reports how many rows', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Rejects one row with a SQLite trigger; the batching under test does not depend on the engine.');
    }

    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
    $this->artisan('migrate');

    DB::statement("create trigger reject_one before insert on secure_field_audit_logs when new.model_id = '75' begin select raise(abort, 'rejected'); end");

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')
        ->once()
        ->withArgs(fn ($message) => str_contains((string) $message, '50 decryption events lost'));
    Log::shouldReceive('channel')->with('audit-test')->andReturn($logger);

    recordDecryptions(100);
    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(50);
});

test('audit rows survive a transaction that rolls back', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    try {
        DB::transaction(function () {
            recordDecryptions(1000);

            throw new RuntimeException('the application rolls back');
        });
    } catch (RuntimeException) {
    }

    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1000);
});

test('a queue job boundary writes the buffer and ends deduplication', function (string $event) {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    $user = TestUser::create(['email' => 'job@example.com']);
    $job = Mockery::mock(Job::class);
    $end = fn () => event(match ($event) {
        'processed' => new JobProcessed('database', $job),
        'exception' => new JobExceptionOccurred('database', $job, new RuntimeException('attempt failed')),
        'failed' => new JobFailed('database', $job, new RuntimeException('job failed')),
    });

    TestUser::find($user->id)->email;
    $end();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1);

    TestUser::find($user->id)->email;
    $end();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(2);
})->with(['processed', 'exception', 'failed']);

test('a job that ends inside a transaction that rolls back keeps its audit rows', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    $user = TestUser::create(['email' => 'sync@example.com']);

    try {
        DB::transaction(function () use ($user) {
            TestUser::find($user->id)->email;
            event(new JobProcessed('sync', Mockery::mock(Job::class)));

            throw new RuntimeException('the application rolls back');
        });
    } catch (RuntimeException) {
    }

    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1);
});

test('the write at the buffer limit does not reset deduplication', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    recordDecryptions(1000);
    app(AuditLogger::class)->logDecryption((new TestUser)->forceFill(['id' => 1]), 'email');
    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1000);
});

test('a job run synchronously inside a request does not reset its deduplication', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
    config()->set('queue.default', 'sync');

    $user = TestUser::create(['email' => 'sync@example.com']);

    TestUser::find($user->id)->email;
    NoopJob::dispatch();
    TestUser::find($user->id)->email;
    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1);
});

test('a long-running process does not hold every audit row until it ends', function () {
    $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

    recordDecryptions(1000);

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1000);

    app()->terminate();

    expect(DB::table('secure_field_audit_logs')->count())->toBe(1000);
});
