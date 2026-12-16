<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use VimaTech\SecureFields\Traits\HasSearchableFields;

/**
 * @property string|null $email
 */
class StandaloneSearchableTestUser extends Model
{
    use HasSearchableFields;

    protected $table = 'test_users';

    protected $guarded = [];

    /** @var array<string> */
    protected array $secureSearchable = ['email'];

    public function assignEmail(?string $email): void
    {
        if ($email !== null) {
            $this->secureFieldValues['email'] = $email;
        }

        $this->email = $email;
    }
}
