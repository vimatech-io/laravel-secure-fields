<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use Illuminate\Database\Eloquent\Casts\Attribute;

class MutatedSecureFieldTestUser extends TestUser
{
    /** @return Attribute<never, string> */
    protected function ssn(): Attribute
    {
        return Attribute::make(set: fn (string $value) => trim($value));
    }

    public function setNotesAttribute(string $value): void
    {
        $this->attributes['notes'] = trim($value);
    }
}
