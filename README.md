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

Apps that store sensitive data sooner or later need to:

- encrypt PII at rest;
- search encrypted data without decrypting every row;
- rotate keys, and resume safely when a rotation is interrupted;
- keep plaintext out of API responses.

This package does that at the field level, with a normal Eloquent API.

| Feature | Supported |
|---|---|
| AES-256-GCM encryption, random IV, auth tag check | Yes |
| Exact-match search on encrypted fields (blind index) | Yes |
| Key rotation command | Yes |
| Field masking | Yes |
| Encrypted JSON fields | Yes |
| Hidden from serialization | Yes |
| Audit logging | Yes |
| Facade | Yes |
| LIKE or partial search | No, by design |
| Homomorphic encryption | No |
| UI components | No |

### Compared with Laravel's built-in encryption

Laravel's `encrypt()` and `Crypt` facade are general-purpose. They have no search, no field-level tooling and no rotation command. This package covers those gaps for Eloquent model fields. The two work side by side.

## Requirements

- PHP 8.3 to 8.5
- Laravel 12 or 13
- OpenSSL extension

## Installation

```bash
composer require vimatech/laravel-secure-fields
php artisan vendor:publish --tag=secure-fields-config
```

To use audit logging with the database driver, also publish the migration:

```bash
php artisan vendor:publish --tag=secure-fields-migrations
php artisan migrate
```

## Generating keys

> **Important:** `SECURE_FIELDS_KEY` is required to encrypt or decrypt anything. `SECURE_FIELDS_HASH_KEY` is required as soon as a model has searchable fields, when one is assigned or searched. If the key an operation needs is missing, the package refuses to run. It does not fall back to a key derived from `APP_KEY`. That fallback would tie your data to `APP_KEY`: rotating it, a routine Laravel operation, would make every encrypted value unreadable, and a leaked `APP_KEY` would expose sessions, cookies and all field ciphertext at once.
>
> If you do want the derivation, set `derive_keys_from_app_key` to `true`. It is never the default.

Generate a 32-byte encryption key (base64):

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Generate a hash key (hex works):

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Add both to your `.env`:

```env
SECURE_FIELDS_KEY=<output of first command>
SECURE_FIELDS_HASH_KEY=<output of second command>
```

- `SECURE_FIELDS_KEY`: 32 bytes, base64-encoded.
- `SECURE_FIELDS_HASH_KEY`: at least 32 characters, used as is as the HMAC key.

Both are checked the first time the package encrypts, hashes or decrypts something, not at boot. An app that never touches a secure field still starts.

## Quick start

### 1. Add encrypted fields to your model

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

### 2. Create your migration

```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->text('email');                       // required field, not nullable
    $table->string('email_hash', 64);            // blind index for searching
    $table->text('phone')->nullable();           // optional field
    $table->string('phone_hash', 64)->nullable();
    $table->text('ssn');
    $table->text('metadata')->nullable();        // optional JSON field
    $table->timestamps();
});
```

> **Use `TEXT` columns** for encrypted fields. A payload is about 1.8 times the size of the plaintext, plus a fixed overhead. A MySQL `TEXT` column holds 65,535 bytes, which caps the plaintext at about 36 KB. Use `MEDIUMTEXT` or `LONGTEXT` for larger values. Add `nullable()` only if the field is really optional. The cast handles `null` either way.

> **Do not add a set mutator to an encrypted field.** Eloquent runs a set mutator (`Attribute::make(set: ...)` or `setEmailAttribute()`) instead of the cast, so the value would be stored in clear. The package refuses the assignment with a `SecureFieldsException`. It cannot see a mutator on another attribute that writes the encrypted column directly, so never do that either. Transform the value before you assign it.

### 3. Use it

```php
// Create: encrypted automatically
$user = User::create([
    'email' => 'john@example.com',
    'phone' => '+1234567890',
    'ssn'   => '123-45-6789',
    'metadata' => ['plan' => 'premium', 'preferences' => ['dark_mode' => true]],
]);

// Read: decrypted automatically
echo $user->email; // "john@example.com"

// The database only ever holds ciphertext.
```

## Searching encrypted fields

```php
// Exact match on an encrypted field
$user = User::secureWhere('email', 'john@example.com')->first();

// Chain it with other conditions
$users = User::secureWhere('phone', '+1234567890')
    ->where('active', true)
    ->get();
```

Next to each encrypted value, the package stores a deterministic HMAC-SHA256 hash. A search hashes your term and queries that column, so the data stays encrypted. The hash is one-way.

How the index is kept:

1. When you assign a searchable field, the cast encrypts the value and writes `HMAC-SHA256(plaintext)` to the `{field}_hash` column. `save()`, `saveQuietly()` and saves inside `withoutEvents()` all keep it current. Setting the field to `null` sets the hash to `null`.
2. When you search, the term is hashed and compared with that column.

If your columns are named differently, override `getSearchIndexColumn()` on your model.

### What counts as a match

Before hashing, a value goes through `mb_strtolower(trim($value), 'UTF-8')`, on write and on search. These three searches find the same record:

```php
User::secureWhere('email', 'John@Example.COM')
User::secureWhere('email', '  john@example.com  ')
User::secureWhere('email', 'john@example.com')
```

That is the whole rule, and it is narrower than it looks:

- `trim()` removes spaces, tabs, line breaks, NUL and vertical tabs. It does not remove a non-breaking space (U+00A0) or other Unicode spaces.
- Lowercasing uses Unicode's default mapping, so `ÉLODIE` matches `élodie`. It is not locale-aware (Turkish `İ` does not become `i`) and it is not full case folding (`STRASSE` does not match `straße`).
- There is no Unicode normalisation. `é` as one code point (NFC) and as `e` plus a combining accent (NFD) hash differently.

If your data can contain any of these, normalise values in your app before you assign them.

## Masking

Encrypted fields are hidden from `toArray()` and `toJson()` by default. `toMaskedArray()` shows them masked.

```php
$user->masked('phone');       // "*******7890"
$user->masked('ssn');         // "*******6789"
$user->masked('phone', 2);    // "*********90"
$user->masked('phone', 0);    // "***********" (fully masked)
$user->masked('phone', -2);   // throws SecureFieldsException

// All model fields, with secure fields replaced by masked values
$user->toMaskedArray();       // ['id' => 1, 'phone' => '*******7890', ...]
```

A `SecureJson` field has no string to mask, so `toMaskedArray()` leaves it out, as `toArray()` does.

Both arguments default to `masking.visible_end` and `masking.character` from the config, so changing them there changes `masked()` and `toMaskedArray()` together. Pass an argument to override the config for one call:

```php
$user->masked('phone', visibleEnd: 4, maskChar: '#'); // "#######7890"
```

## Encrypted JSON fields

```php
protected $casts = [
    'metadata' => SecureJson::class,
];

// Works like a normal JSON cast, encrypted at rest
$user->metadata = ['api_key' => 'sk_live_...', 'tokens' => 42];
$user->save();

echo $user->metadata['api_key']; // "sk_live_..."
```

The value must encode to a JSON object or array. A scalar (`'hello'`, `42`, `true`) is refused with a `SecureFieldsException`. Use a `SecureField` cast for a single value.

## Serialization

Encrypted fields are hidden from `toArray()` and `toJson()`, so they do not leak into API responses or logs.

```php
$user->toArray();        // email, phone and ssn are left out
$user->toSecureArray();  // same: always leaves out every encrypted field
$user->toMaskedArray();  // encrypted strings masked, encrypted JSON left out
```

## Key rotation

`secure-fields:rotate` re-encrypts every field value with the new key, once `SECURE_FIELDS_KEY` already points to it. It reads the table on the model's own connection and ignores global scopes, so soft-deleted rows and rows of every tenant are rotated too. The model must use `HasSecureFields`.

> **Rotation is not zero-downtime.** The package reads with a single key and stores no key identifier in the payload. From the moment `SECURE_FIELDS_KEY` points to the new key until the command finishes, reading a value that is not rotated yet throws a `DecryptionException`. Run the rotation in a maintenance window, or keep the app from reading the affected models until it completes.

Writes during a rotation are safe. Each value is written back only if the row still holds the payload the command read. If your app saves a value while its chunk is in flight, your write is kept, never replaced by the old value re-encrypted. The command reports how many records it left that way. Re-run it if any of them may have been written with the old key.

### Steps

1. Generate a new key: `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`
2. Set `SECURE_FIELDS_KEY` in `.env` to the new key.
3. Run the command with the **old** key.
4. Check your data.
5. Remove the old key from backups and records.

### Running it

By default the command asks for the old key through a hidden prompt, so the key stays out of process listings and shell history:

```bash
# Hidden prompt (recommended)
php artisan secure-fields:rotate "App\Models\User"
# > Enter the old encryption key (base64): [hidden input]

# Pass the key as an option, for scripts
# WARNING: --old-key shows up in `ps aux` and in shell history
php artisan secure-fields:rotate "App\Models\User" --old-key=BASE64_OLD_KEY

# Preview without writing anything
php artisan secure-fields:rotate "App\Models\User" --dry-run

# Rotate specific fields, in chunks of 1000
php artisan secure-fields:rotate "App\Models\User" \
    --fields=email \
    --fields=phone \
    --chunk=1000
```

The command asks for confirmation before it writes. Add `--force` to skip that question in a script.

> **For automated pipelines,** read the old key from a secrets manager inside a wrapper script rather than typing it on the command line:
> ```bash
> OLD_KEY=$(vault kv get -field=old_key secret/secure-fields)
> php artisan secure-fields:rotate "App\Models\User" --old-key="$OLD_KEY" --force
> ```
> The key still appears in `ps aux` while the command runs.

### Interrupted rotations

The command is idempotent. It tries each value against the current key first and leaves it alone if it already reads. If a run dies halfway (timeout, deployment, lost connection), run the same command again. There is nothing to repair by hand.

A value that neither key can read is corrupt. The command stops there, writes nothing for the batch it stopped in, and names the affected key in the application log. Repair the record and run it again. With `--continue-on-error`, the command rotates everything else and leaves the unreadable values in place. It still exits non-zero.

### Rotating the hash key

`SECURE_FIELDS_HASH_KEY` is separate from the encryption key. It is used only for blind indexes. If you change it:

1. Every existing blind index becomes invalid. `secureWhere()` returns nothing for existing records until their indexes are rebuilt.
2. No command rebuilds them. A record is re-indexed when you re-assign its searchable fields and save it. Rotate the hash key only in a maintenance window where you can do that.

## Audit logging

The package can record each time an encrypted attribute is read through its casts: who read which field, and when.

```env
SECURE_FIELDS_AUDIT=true
SECURE_FIELDS_AUDIT_DRIVER=database   # 'database' or 'log'
SECURE_FIELDS_AUDIT_CHANNEL=stack     # Laravel log channel (for the 'log' driver)
```

### What is logged

| Event | Trigger | Recorded fields |
|---|---|---|
| `decrypt` | Reading an encrypted attribute | `model_type`, `model_id`, `field`, `user_id`, `action`, `ip_address`, `user_agent` |
| `key_rotation` | `secure-fields:rotate` completes | `model_type`, `field` (`*`), `user_id`, `action`, `ip_address`, `user_agent`, `metadata` (`records_processed`) |

These are the columns of the `secure_field_audit_logs` table. The `log` driver writes the same events to your channel with different context keys. It names the model class `model` instead of `model_type`, and it has no `user_agent`. A `decrypt` entry carries `model_id`, `field`, `user_id`, `action` and `ip_address`. A `key_rotation` entry carries only `model`, `ip_address` and `records_processed` (top level, not under `metadata`).

The table stores `ip_address` and `user_agent` in clear. They are personal data. Your application decides how long to keep them.

### Deduplication

Within one request or queue job, a given `(model, id, field)` is logged at most once, however often you read it. Iterating over a collection does not flood the log.

### Database driver

With `SECURE_FIELDS_AUDIT_DRIVER=database`, rows are buffered in memory and written in batched INSERTs of 50 rows, not one INSERT per read. A request that reads fewer than 1,000 encrypted values writes nothing until it terminates, so the hot path has no synchronous database write.

The buffer is written:

1. when the application terminates, at the end of each request;
2. after each queue job run by a worker, whether it was processed, failed, or failed and was released for a retry (a `sync` job belongs to the request that dispatched it and does not trigger a write);
3. as soon as it holds 1,000 rows.

A write that would fall inside an open database transaction on the audit table's connection waits until a write can happen outside one, at the latest when the application terminates. This way a rolled-back application transaction cannot take the audit rows with it. Within one request or job, the deduplication keys stay in memory, one per distinct `(model, id, field)` read.

If a write fails, the failure and the number of rows lost are reported as an `error` on the configured audit channel. It is never swallowed. A process killed mid-request still loses its buffered rows, so treat the trail as an access record, not a transactional one.

Publish and run the audit migration before you enable the database driver:

```bash
php artisan vendor:publish --tag=secure-fields-migrations
php artisan migrate
```

### Worker mode (Octane, FrankenPHP, Swoole, RoadRunner)

`AuditLogger` is bound with `scoped()`, so a runner that clears scoped bindings between requests (Laravel Octane does) gives each request a fresh logger.

The package does not rely on that. Laravel clears scoped bindings in one place only, between queue jobs. The HTTP kernel never does, and neither does `Application::terminate()`. Under a hand-written worker script (`frankenphp_handle_request()` without Octane), the container keeps whatever it already resolved. A package that relied on the binding lifetime would carry state from one request into the next.

So the package resets its own state. The deduplication cache and the pending batch are cleared when the application terminates and when a queue job ends. The flush acts on the logger of the container serving the request, which under Octane is the request's clone of the application, not the one booted at startup. Nothing crosses a request or job boundary under Octane, a queue worker or a bare worker loop. The test suite covers each, including a request served from a cloned application.

Nothing else on the logger is tied to a request: the IP address and user agent are read when an event is recorded, never cached on the instance.

### Log driver

The `log` driver writes to a Laravel log channel with no extra database queries. It suits high-throughput apps.

```env
SECURE_FIELDS_AUDIT=true
SECURE_FIELDS_AUDIT_DRIVER=log
SECURE_FIELDS_AUDIT_CHANNEL=daily
```

## Facade

```php
use VimaTech\SecureFields\Facades\SecureFields;

// Encrypt and decrypt by hand
$encrypted = SecureFields::encrypt('sensitive data');
$decrypted = SecureFields::decrypt($encrypted);

// Hash for searching
$hash = SecureFields::hash('john@example.com');
$matches = SecureFields::verifyHash('john@example.com', $hash); // true
```

## Configuration

```php
// config/secure-fields.php

return [
    // Base64-encoded 32-byte encryption key. REQUIRED: see "Generating keys".
    // Without it, and without derive_keys_from_app_key, the package refuses to encrypt.
    'key' => env('SECURE_FIELDS_KEY'),

    // Derive both keys from APP_KEY when no dedicated key is set.
    // Off by default: every stored value would depend on APP_KEY.
    'derive_keys_from_app_key' => env('SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY', false),

    'hashing' => [
        // At least 32 characters, used as is as the HMAC key. REQUIRED.
        // Without it, and without derive_keys_from_app_key, the package refuses to hash.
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

### Environment variables

```env
# Encryption key: 32 bytes, base64-encoded (REQUIRED)
SECURE_FIELDS_KEY=

# Hash key for blind indexes: at least 32 characters (REQUIRED)
SECURE_FIELDS_HASH_KEY=

# Derive both keys from APP_KEY instead of setting them.
# Leave false unless you accept that rotating APP_KEY destroys your data.
SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY=false

# Audit logging
SECURE_FIELDS_AUDIT=false
SECURE_FIELDS_AUDIT_DRIVER=log
SECURE_FIELDS_AUDIT_CHANNEL=stack
```

## Full example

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

    protected array $secureSearchable = ['email', 'phone'];
}

$user = User::create([
    'email'    => 'john@example.com',
    'phone'    => '+1234567890',
    'ssn'      => '123-45-6789',
    'metadata' => ['plan' => 'premium'],
]);

$user->email;           // "john@example.com" (decrypted)
$user->masked('phone'); // "*******7890"
$user->masked('ssn');   // "*******6789"

// Search
User::secureWhere('email', 'john@example.com')->first();
User::secureWhere('email', 'JOHN@EXAMPLE.COM')->first(); // same result: case is ignored

// Serialization is safe by default
$user->toArray();       // email, phone, ssn left out
$user->toMaskedArray(); // ['id' => 1, 'email' => '************.com', ...]
```

## Security notes

### Encryption

- **AES-256-GCM**: authenticated encryption, so you get confidentiality and integrity.
- The ciphertext is **not bound to its row or column** (no associated data). A payload copied from one row or field to another under the same key decrypts without error. Integrity covers a value being altered, not a value being moved.
- Each encryption uses a **new random 12-byte IV**. No IV is reused.
- A **16-byte authentication tag** detects tampering.
- Deriving keys from `APP_KEY` with **HKDF** is available. It is off by default and you must opt in.

### Key management

- Set **dedicated** `SECURE_FIELDS_KEY` and `SECURE_FIELDS_HASH_KEY` values, separate from `APP_KEY`.
- Deriving from `APP_KEY` couples your session and cookie security to your field encryption. A leaked `APP_KEY` exposes both, and rotating it makes every encrypted value unreadable.
- In production, keep keys in a secrets manager (AWS Secrets Manager, HashiCorp Vault, etc.) rather than `.env` files.

### Searchable fields

- Blind indexes use **HMAC-SHA256** with a separate key.
- Indexes allow **exact match only**: no partial search, no LIKE.
- The hash is **deterministic** and **one-way**: it cannot be reversed to plaintext.
- `SecureFields::verifyHash()` compares in constant time. `secureWhere()` is a plain SQL equality on the hash column.
- Search values are lowercased and trimmed before hashing, with no Unicode normalisation (see *What counts as a match*).

### Good practice

- Rotate encryption keys periodically.
- Enable audit logging in production (`SECURE_FIELDS_AUDIT=true`).
- Never log decrypted sensitive values.
- Configure the `TrustProxies` middleware so audit records get the right IP address.

## Scope

The package covers field-level encryption, blind-index search, key rotation and serialization safety. It is backend-only and does not ship UI.

It is not a permissions framework, a full-disk encryption system or a key management service.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan
composer format    # Pint
```

## Contributing

Pull requests are welcome. Tests, PHPStan and Pint must pass. See [CONTRIBUTING](https://github.com/vimatech-io/laravel-secure-fields/blob/main/CONTRIBUTING.md) for the details.

## Security vulnerabilities

Please do not open a public issue. Read the [security policy](https://github.com/vimatech-io/laravel-secure-fields/blob/main/SECURITY.md) to report one.

## License

The MIT License (MIT). See the [license file](https://github.com/vimatech-io/laravel-secure-fields/blob/main/LICENSE.md) for more information.

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-secure-fields), Senior Laravel Consultant for SaaS.
