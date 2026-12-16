<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use VimaTech\SecureFields\Traits\HasSearchableFields;

class StandaloneSearchableTestUser extends Model
{
    use HasSearchableFields;

    protected $table = 'test_users';

    protected $guarded = [];

    protected array $secureSearchable = ['email'];

    public function assignEmail(?string $email): void
    {
        if ($email !== null) {
            $this->secureFieldValues['email'] = $email;
        }

        $this->email = $email;
    }
}
