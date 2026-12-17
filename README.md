<a href="https://vimatech.io/open-source">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://vimatech.io/packages/header/laravel-secure-fields/dark.webp">
    <img alt="Laravel Secure Fields" src="https://vimatech.io/packages/header/laravel-secure-fields/light.webp">
  </picture>
</a>

# Encrypted Eloquent fields you can still search

[![CI](https://github.com/vimatech-io/laravel-secure-fields/actions/workflows/ci.yml/badge.svg)](https://github.com/vimatech-io/laravel-secure-fields/actions/workflows/ci.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/vimatech/laravel-secure-fields.svg)](https://packagist.org/packages/vimatech/laravel-secure-fields)
[![Total Downloads](https://img.shields.io/packagist/dt/vimatech/laravel-secure-fields.svg)](https://packagist.org/packages/vimatech/laravel-secure-fields)
[![License](https://img.shields.io/packagist/l/vimatech/laravel-secure-fields.svg)](https://packagist.org/packages/vimatech/laravel-secure-fields)


Laravel Secure Fields encrypts sensitive Eloquent fields with AES-256-GCM. You can still search them, mask them and rotate their keys.

## Why Laravel Secure Fields?

Laravel's own `encrypt()` and the `Crypt` facade have no search, no field-level tools and no rotation command. This package adds them for model fields, with a normal Eloquent API. The two work side by side.

- Search encrypted data without decrypting every row.
- Rotate keys, and resume safely when a rotation stops halfway.
- Keep plaintext out of API responses.

## Features

| Feature | Supported |
|---|---|
| AES-256-GCM encryption, random IV, auth tag check | Yes |
| Exact-match search on encrypted fields (blind index) | Yes |
| Key rotation command | Yes |
| Field masking | Yes |
| Encrypted JSON fields | Yes |
| Hidden from serialization | Yes |
| Audit logging | Yes |
| LIKE or partial search | No, by design |

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 12 or 13
- OpenSSL extension

## Installation

```bash
composer require vimatech/laravel-secure-fields
php artisan vendor:publish --tag=secure-fields-config
```

Generate two keys and add them to `.env`:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"   # SECURE_FIELDS_KEY
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"         # SECURE_FIELDS_HASH_KEY
```

```env
SECURE_FIELDS_KEY=<output of the first command>
SECURE_FIELDS_HASH_KEY=<output of the second command>
```

The hash key is needed only for searchable fields.

## Quick start

Add encrypted fields to your model:

```php
use VimaTech\SecureFields\Casts\SecureField;
use VimaTech\SecureFields\Casts\SecureJson;
use VimaTech\SecureFields\Traits\HasSecureFields;

class User extends Model
{
    use HasSecureFields;

    protected $casts = [
        'email'    => SecureField::class,
        'phone'    => SecureField::class,
        'ssn'      => SecureField::class,
        'metadata' => SecureJson::class,
    ];

    protected array $secureSearchable = [
        'email',
        'phone',
    ];
}
```

Create the migration. Each searchable field has a `{field}_hash` column, and encrypted fields use `TEXT` columns:

```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->text('email');
    $table->string('email_hash', 64);
    $table->text('phone')->nullable();
    $table->string('phone_hash', 64)->nullable();
    $table->text('ssn');
    $table->text('metadata')->nullable();
    $table->timestamps();
});
```

Use it:

```php
$user = User::create([
    'email' => 'john@example.com',
    'phone' => '+1234567890',
    'ssn'   => '123-45-6789',
    'metadata' => ['plan' => 'premium'],
]);

echo $user->email; // "john@example.com", decrypted for you

$found = User::secureWhere('email', 'john@example.com')->first();

$user->masked('phone'); // "*******7890"
```

The database only ever holds ciphertext. Encrypted fields are left out of `toArray()` and `toJson()`.

- Never add a set mutator to an encrypted field: Eloquent would store the value in clear. The package refuses it with a `SecureFieldsException`.
- Key rotation is not zero-downtime. Run `secure-fields:rotate` in a maintenance window.
- Search is exact match, lowercased and trimmed. Normalise anything else before you assign it.

## Documentation

- [Keys](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/keys.md): generate, store and configure the two keys, and why there is no `APP_KEY` fallback.
- [Models and columns](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/models-and-columns.md): casts, column types, JSON fields and set mutators.
- [Searching](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/searching.md): how the blind index works and what counts as a match.
- [Masking and serialization](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/masking.md): hide or mask fields in arrays and responses.
- [Facade](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/facade.md): encrypt, decrypt and hash by hand.
- [Key rotation](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/key-rotation.md): the `secure-fields:rotate` command, interrupted runs and the hash key.
- [Audit logging](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/audit-logging.md): record who read which field, with the database or log driver.
- [Worker mode](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/worker-mode.md): audit logging under Octane, FrankenPHP and queue workers.
- [Configuration](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/configuration.md): every option in `config/secure-fields.php`.
- [Security notes](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/security-notes.md): what the encryption and the index guarantee.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan
composer format    # Pint
```

## Changelog

See [CHANGELOG](https://github.com/vimatech-io/laravel-secure-fields/blob/main/CHANGELOG.md). Upgrade notes for each version are in the same file.

## Contributing

Contributions are welcome. Run `composer test`, `composer analyse` and `composer format` before you open a pull request. See [CONTRIBUTING](https://github.com/vimatech-io/laravel-secure-fields/blob/main/CONTRIBUTING.md).

## Security

Do not open a public issue for a vulnerability. Follow the [security policy](https://github.com/vimatech-io/laravel-secure-fields/blob/main/SECURITY.md).

## License

MIT. See the [license file](https://github.com/vimatech-io/laravel-secure-fields/blob/main/LICENSE.md).

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-secure-fields), senior software and AI engineer, Laravel specialist.
