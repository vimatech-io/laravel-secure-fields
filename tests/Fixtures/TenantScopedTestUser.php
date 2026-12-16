<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

class TenantScopedTestUser extends TestUser
{
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', fn (Builder $query) => $query->where('phone', 'current-tenant'));
    }
}
