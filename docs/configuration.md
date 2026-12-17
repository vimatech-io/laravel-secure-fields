# Configuration

Every option in `config/secure-fields.php`, and the types each one accepts.

Publish the file with `php artisan vendor:publish --tag=secure-fields-config`.

```php
// config/secure-fields.php

return [
    // Base64-encoded 32-byte encryption key. REQUIRED: see "Keys".
    // Without it, and without derive_keys_from_app_key, the package refuses to encrypt.
    'key' => env('SECURE_FIELDS_KEY'),

    // Derive both keys from APP_KEY when no dedicated key is set.
    // Off by default: every stored value would depend on APP_KEY.
    'derive_keys_from_app_key' => env('SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY', false),

    'hashing' => [
        // At least 32 characters, used as is as the HMAC key.
        // Required for searchable fields. Without it, and without
        // derive_keys_from_app_key, the package refuses to hash.
        'key' => env('SECURE_FIELDS_HASH_KEY'),
    ],

    'masking' => [
        'character'   => '*',
        'visible_end' => 4,
    ],

    'audit' => [
        'enabled'     => env('SECURE_FIELDS_AUDIT', false),
        'driver'      => env('SECURE_FIELDS_AUDIT_DRIVER', 'log'), // 'database' or 'log'
        'log_channel' => env('SECURE_FIELDS_AUDIT_CHANNEL', 'stack'),
    ],
];
```

`masking.visible_end` must be an integer. `masking.character`, `audit.driver` and `audit.log_channel` must be strings. Any other type raises an `InvalidArgumentException` naming the key.

See [Keys](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/keys.md), [Masking](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/masking.md) and [Audit logging](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/audit-logging.md) for what each option does.
