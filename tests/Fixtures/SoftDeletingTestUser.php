<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use Illuminate\Database\Eloquent\SoftDeletes;

class SoftDeletingTestUser extends TestUser
{
    use SoftDeletes;
}
