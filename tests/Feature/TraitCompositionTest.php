<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use VimaTech\SecureFields\Tests\Fixtures\BothTraitsTestUser;

beforeEach(function () {
    $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
});

test('a model may declare both HasSecureFields and HasSearchableFields', function () {
    $user = BothTraitsTestUser::create(['email' => 'both@example.com']);

    $user->email = 'changed@example.com';
    $user->save();

    expect(DB::table('test_users')->where('id', $user->id)->value('email'))->not->toContain('changed')
        ->and(BothTraitsTestUser::secureWhere('email', 'changed@example.com')->value('id'))->toBe($user->id)
        ->and(BothTraitsTestUser::secureWhere('email', 'both@example.com')->exists())->toBeFalse();
});
