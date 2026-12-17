<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

class PlaintextFillingTestUser extends TestUser
{
    public function rememberPlaintext(string $field, string $plaintext): void
    {
        $this->secureFieldValues[$field] = $plaintext;
    }
}
