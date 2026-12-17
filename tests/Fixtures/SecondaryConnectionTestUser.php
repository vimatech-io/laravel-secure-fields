<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

class SecondaryConnectionTestUser extends TestUser
{
    protected $connection = 'secondary';
}
