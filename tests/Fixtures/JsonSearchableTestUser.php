<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

class JsonSearchableTestUser extends TestUser
{
    /** @var array<string> */
    protected array $secureSearchable = ['metadata'];
}
