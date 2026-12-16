<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use VimaTech\SecureFields\Contracts\Encryptor;
use VimaTech\SecureFields\Services\SecureFieldsManager;
use VimaTech\SecureFields\Tests\Fixtures\SecondaryConnectionTestUser;
use VimaTech\SecureFields\Tests\Fixtures\SoftDeletingTestUser;
use VimaTech\SecureFields\Tests\Fixtures\TenantScopedTestUser;
use VimaTech\SecureFields\Tests\Fixtures\TestUser;

function swapEncryptionKey(string $key): void
{
    config()->set('secure-fields.key', $key);
    app()->forgetInstance(Encryptor::class);
    app()->forgetInstance(SecureFieldsManager::class);
}

beforeEach(function () {
    $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

    $this->oldKey = base64_encode(random_bytes(32));
    $this->newKey = base64_encode(random_bytes(32));

    swapEncryptionKey($this->oldKey);
});

function rotateTestUsers(array $extra = []): PendingCommand
{
    return test()->artisan('secure-fields:rotate', array_merge([
        'model' => TestUser::class,
        '--old-key' => test()->oldKey,
        '--force' => true,
    ], $extra));
}

test('a second rotation leaves every already-rotated value untouched', function () {
    $user = TestUser::create([
        'email' => 'rotate@example.com',
        'phone' => '+1234567890',
    ]);

    swapEncryptionKey($this->newKey);

    rotateTestUsers()->assertExitCode(0);

    $afterFirst = DB::table('test_users')->where('id', $user->id)->first();
    expect(TestUser::find($user->id)->email)->toBe('rotate@example.com');

    rotateTestUsers()->assertExitCode(0);

    $afterSecond = DB::table('test_users')->where('id', $user->id)->first();

    expect($afterSecond->email)->toBe($afterFirst->email)
        ->and($afterSecond->phone)->toBe($afterFirst->phone)
        ->and(TestUser::find($user->id)->email)->toBe('rotate@example.com');
});

test('rotation stops on a value neither key can read and writes nothing for that batch', function () {
    $user = TestUser::create(['email' => 'good@example.com']);

    swapEncryptionKey($this->newKey);

    DB::table('test_users')->insert([
        'id' => $user->id + 1,
        'email' => 'not a valid payload',
    ]);

    $before = DB::table('test_users')->where('id', $user->id)->value('email');

    rotateTestUsers()->assertExitCode(1);

    expect(DB::table('test_users')->where('id', $user->id)->value('email'))->toBe($before);
});

test('--continue-on-error rotates what it can and still reports failure', function () {
    $user = TestUser::create(['email' => 'good@example.com']);

    swapEncryptionKey($this->newKey);

    DB::table('test_users')->insert([
        'id' => $user->id + 1,
        'email' => 'not a valid payload',
    ]);

    $before = DB::table('test_users')->where('id', $user->id)->value('email');

    rotateTestUsers(['--continue-on-error' => true])->assertExitCode(1);

    expect(DB::table('test_users')->where('id', $user->id)->value('email'))->not->toBe($before)
        ->and(TestUser::find($user->id)->email)->toBe('good@example.com');
});

test('rotation reaches soft-deleted rows', function () {
    $user = SoftDeletingTestUser::create(['email' => 'trashed@example.com']);
    $user->delete();

    swapEncryptionKey($this->newKey);

    rotateTestUsers(['model' => SoftDeletingTestUser::class])->assertExitCode(0);

    expect(SoftDeletingTestUser::withTrashed()->find($user->id)->email)->toBe('trashed@example.com');
});

test('rotation reaches rows a global scope hides', function () {
    $user = TenantScopedTestUser::create(['email' => 'other-tenant@example.com']);

    swapEncryptionKey($this->newKey);

    rotateTestUsers(['model' => TenantScopedTestUser::class])->assertExitCode(0);

    expect(TenantScopedTestUser::withoutGlobalScopes()->find($user->id)->email)->toBe('other-tenant@example.com');
});

test('rotation writes through the model connection, not the default one', function () {
    config()->set('database.connections.secondary', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);

    Schema::connection('secondary')->create('test_users', function (Blueprint $table) {
        $table->id();
        $table->text('email')->nullable();
        $table->string('email_hash', 64)->nullable();
        $table->text('phone')->nullable();
        $table->string('phone_hash', 64)->nullable();
        $table->timestamps();
    });

    $user = SecondaryConnectionTestUser::create(['email' => 'secondary@example.com']);
    $defaultRow = TestUser::create(['email' => 'default@example.com']);
    $defaultBefore = DB::table('test_users')->where('id', $defaultRow->id)->value('email');

    swapEncryptionKey($this->newKey);

    rotateTestUsers(['model' => SecondaryConnectionTestUser::class])->assertExitCode(0);

    expect(SecondaryConnectionTestUser::find($user->id)->email)->toBe('secondary@example.com')
        ->and(DB::table('test_users')->where('id', $defaultRow->id)->value('email'))->toBe($defaultBefore);
});

test('--continue-on-error carries on past a payload whose structure is malformed', function () {
    $users = collect(range(1, 3))->map(fn ($i) => TestUser::create(['email' => "r{$i}@example.com"]));

    DB::table('test_users')->where('id', $users[1]->id)->update([
        'email' => base64_encode(json_encode(['iv' => ['x'], 'ciphertext' => 'a', 'tag' => 'b'])),
    ]);

    swapEncryptionKey($this->newKey);

    rotateTestUsers(['--continue-on-error' => true])->assertExitCode(1);

    expect(TestUser::find($users[0]->id)->email)->toBe('r1@example.com')
        ->and(TestUser::find($users[2]->id)->email)->toBe('r3@example.com');
});

test('a value the application rewrites while its chunk is in flight is not overwritten', function () {
    $user = TestUser::create(['email' => 'before@example.com']);

    swapEncryptionKey($this->newKey);

    $written = false;
    DB::listen(function ($query) use (&$written, $user) {
        if (! $written && str_starts_with(strtolower($query->sql), 'select') && str_contains(strtolower($query->sql), 'limit')) {
            $written = true;
            DB::table('test_users')->where('id', $user->id)->update([
                'email' => app(Encryptor::class)->encrypt('after@example.com'),
            ]);
        }
    });

    rotateTestUsers()
        ->expectsOutputToContain('Changed by the application during the run, left as written: 1')
        ->assertExitCode(0);

    expect(TestUser::find($user->id)->email)->toBe('after@example.com');
});

test('the announced total counts rows a global scope hides', function () {
    SoftDeletingTestUser::create(['email' => 'live@example.com']);
    SoftDeletingTestUser::create(['email' => 'trashed@example.com'])->delete();

    swapEncryptionKey($this->newKey);

    rotateTestUsers(['model' => SoftDeletingTestUser::class])
        ->expectsOutputToContain('Rotating keys for 2 records')
        ->assertExitCode(0);
});

test('a chunk that fails halfway on the model connection writes none of its rows', function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Rejects one update with a SQLite trigger.');
    }

    config()->set('database.connections.secondary', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);

    Schema::connection('secondary')->create('test_users', function (Blueprint $table) {
        $table->id();
        $table->text('email')->nullable();
        $table->string('email_hash', 64)->nullable();
        $table->text('phone')->nullable();
        $table->string('phone_hash', 64)->nullable();
        $table->timestamps();
    });

    $first = SecondaryConnectionTestUser::create(['email' => 'first@example.com']);
    $second = SecondaryConnectionTestUser::create(['email' => 'second@example.com']);
    $before = DB::connection('secondary')->table('test_users')->where('id', $first->id)->value('email');

    DB::connection('secondary')->statement(
        "create trigger reject_second before update on test_users when old.id = {$second->id} begin select raise(abort, 'rejected'); end"
    );

    swapEncryptionKey($this->newKey);

    expect(fn () => rotateTestUsers(['model' => SecondaryConnectionTestUser::class])->run())->toThrow(Exception::class);

    expect(DB::connection('secondary')->table('test_users')->where('id', $first->id)->value('email'))->toBe($before);
});
