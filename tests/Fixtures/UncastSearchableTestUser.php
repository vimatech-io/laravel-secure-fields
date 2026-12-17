<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use VimaTech\SecureFields\Casts\SecureField;

class UncastSearchableTestUser extends TestUser
{
    protected $casts = [
        'email' => SecureField::class,
    ];
}
