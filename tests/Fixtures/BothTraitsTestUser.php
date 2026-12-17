<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use VimaTech\SecureFields\Casts\SecureField;
use VimaTech\SecureFields\Traits\HasSearchableFields;
use VimaTech\SecureFields\Traits\HasSecureFields;

class BothTraitsTestUser extends Model
{
    use HasSearchableFields;
    use HasSecureFields;

    protected $table = 'test_users';

    protected $guarded = [];

    protected $casts = [
        'email' => SecureField::class,
    ];

    /** @var array<string> */
    protected array $secureSearchable = ['email'];
}
