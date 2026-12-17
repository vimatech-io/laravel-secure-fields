<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use VimaTech\SecureFields\Contracts\HashEngine;
use VimaTech\SecureFields\Exceptions\SecureFieldsException;
use VimaTech\SecureFields\Services\SecureFieldsManager;
use VimaTech\SecureFields\Tests\Fixtures\JsonSearchableTestUser;
use VimaTech\SecureFields\Tests\Fixtures\PlaintextFillingTestUser;
use VimaTech\SecureFields\Tests\Fixtures\StandaloneSearchableTestUser;
use VimaTech\SecureFields\Tests\Fixtures\TestUser;
use VimaTech\SecureFields\Tests\Fixtures\UncastSearchableTestUser;

beforeEach(function () {
    $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
});

test('clearing a searchable field clears its blind index', function () {
    $user = TestUser::create(['email' => 'old@example.com']);

    $user->email = null;
    $user->save();

    expect(DB::table('test_users')->where('id', $user->id)->value('email_hash'))->toBeNull()
        ->and(TestUser::secureWhere('email', 'old@example.com')->exists())->toBeFalse();
});

test('clearing a field indexed by HasSearchableFields alone clears its blind index', function () {
    $user = new StandaloneSearchableTestUser;
    $user->assignEmail('old@example.com');
    $user->save();

    $user->assignEmail(null);
    $user->save();

    expect(DB::table('test_users')->where('id', $user->id)->value('email_hash'))->toBeNull();
});

test('saveQuietly keeps the blind index current', function () {
    $user = TestUser::create(['email' => 'old@example.com']);

    $user->email = 'new@example.com';
    $user->saveQuietly();

    expect(TestUser::secureWhere('email', 'new@example.com')->value('id'))->toBe($user->id)
        ->and(TestUser::secureWhere('email', 'old@example.com')->exists())->toBeFalse();
});

test('createQuietly indexes the new record', function () {
    $user = TestUser::createQuietly(['email' => 'quiet@example.com']);

    expect(TestUser::secureWhere('email', 'quiet@example.com')->value('id'))->toBe($user->id);
});

test('a save inside withoutEvents keeps the blind index current', function () {
    $user = TestUser::create(['email' => 'old@example.com']);

    Model::withoutEvents(function () use ($user) {
        $user->update(['email' => 'new@example.com']);
    });

    expect(TestUser::secureWhere('email', 'new@example.com')->value('id'))->toBe($user->id);
});

test('the blind index is the hash of the assigned value, as in earlier releases', function () {
    $user = TestUser::create(['email' => 'Index@Example.com', 'phone' => '+1234567890']);
    $hash = app(SecureFieldsManager::class);

    $row = DB::table('test_users')->where('id', $user->id)->first();

    expect($row->email_hash)->toBe($hash->hash('Index@Example.com'))
        ->and($row->phone_hash)->toBe($hash->hash('+1234567890'));
});

test('an unsaved model does not carry plaintext when serialized', function () {
    $user = new TestUser(['email' => 'unsaved@example.com', 'ssn' => '123-45-6789']);

    expect(serialize($user))->not->toContain('123-45-6789')
        ->and(serialize($user))->not->toContain('unsaved@example.com');
});

test('a model saved quietly does not carry plaintext when serialized', function () {
    $user = TestUser::create(['email' => 'a@example.com']);

    $user->ssn = '123-45-6789';
    $user->saveQuietly();

    expect(serialize($user))->not->toContain('123-45-6789');
});

test('a searchable field without a secure cast is refused on write', function () {
    $user = new UncastSearchableTestUser;

    expect(fn () => $user->phone = '+1234567890')
        ->toThrow(SecureFieldsException::class, 'phone');
});

test('a searchable field without a secure cast is refused on search', function () {
    expect(fn () => UncastSearchableTestUser::secureWhere('phone', '+1234567890')->get())
        ->toThrow(SecureFieldsException::class, 'phone');
});

test('a refused searchable field leaves nothing in the model to save', function () {
    $user = new UncastSearchableTestUser;

    try {
        $user->phone = '+1234567890';
    } catch (SecureFieldsException) {
    }

    expect($user->getAttributes())->not->toHaveKey('phone');
});

test('on a HasSecureFields model the saving event does not overwrite the index written on assignment', function () {
    $user = new PlaintextFillingTestUser;
    $user->rememberPlaintext('email', 'stale@example.com');
    $user->email = 'current@example.com';
    $user->save();

    expect(TestUser::secureWhere('email', 'current@example.com')->value('id'))->toBe($user->id);
});

test('the blind index of a JSON field hashes exactly the JSON its cast encrypts', function () {
    $user = JsonSearchableTestUser::create(['metadata' => (object) ['plan' => 'premium']]);

    expect(JsonSearchableTestUser::secureWhere('metadata', '{"plan":"premium"}')->value('id'))->toBe($user->id);
});

test('a searchable field whose index cannot be computed is not assigned either', function () {
    $user = TestUser::create(['email' => 'a@example.com']);

    config()->set('secure-fields.hashing.key', null);
    app()->forgetInstance(HashEngine::class);

    expect(fn () => $user->email = 'b@example.com')->toThrow(SecureFieldsException::class);

    $user->saveQuietly();

    expect(TestUser::find($user->id)->email)->toBe('a@example.com');
});
