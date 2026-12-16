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

Laravel Secure Fields lets you encrypt sensitive database fields with AES-256-GCM while preserving a natural Eloquent developer experience: searchable, maskable, and rotatable.

## Why Laravel Secure Fields?

Most Laravel apps storing sensitive data eventually need to answer:

- How do I encrypt PII fields at rest?
- How do I search encrypted data without decrypting everything?
- How do I rotate keys, and resume safely when a rotation is interrupted?
- How do I prevent accidental plaintext leaks in API responses?

Laravel Secure Fields provides a focused encryption layer for that.

## Feature Matrix

| Feature | Supported |
|---|---|
| AES-256-GCM encryption | ✅ |
| Random IV per encryption | ✅ |
| Auth tag validation | ✅ |
| Searchable encrypted fields (blind index) | ✅ |
| Key rotation command | ✅ |
| Field masking | ✅ |
| Encrypted JSON fields | ✅ |
| Serialization protection | ✅ |
| Audit logging | ✅ |
| Facade | ✅ |
| LIKE / partial search | ❌ (by design) |
| Homomorphic encryption | ❌ |
| UI components | ❌ |

## Laravel Secure Fields vs Laravel's Built-in Encryption

Laravel Secure Fields manages:
- **Field-level** encryption with proper AES-256-GCM
- **Searchable** encrypted fields via blind indexes
- **Key rotation** tooling
- **Serialization safety** and masking

Laravel's `encrypt()` / `Crypt` facade:
- General-purpose encryption
- No searchability
- No field-level tooling
- No rotation command

They are complementary: this package is purpose-built for Eloquent model fields.

## Use Cases

- PII storage (SSN, phone, email)
- Encryption at rest for personal and health data
- Payment-related data
- API keys and secrets storage
- Healthcare records
- Legal documents
- Multi-tenant sensitive data

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- OpenSSL extension

## Installation

```bash
composer require vimatech/laravel-secure-fields
```

### Publish config

```bash
php artisan vendor:publish --tag=secure-fields-config
```

### Publish migrations (optional, for audit logging)

```bash
php artisan vendor:publish --tag=secure-fields-migrations
php artisan migrate
```

## Generating Keys

> **Important:** `SECURE_FIELDS_KEY` is required to encrypt or decrypt anything, and `SECURE_FIELDS_HASH_KEY` as soon as a model declares searchable fields (it is needed when such a field is assigned or searched). With the key an operation needs missing, the package refuses rather than falling back to a key derived from `APP_KEY`, because that fallback ties your stored values to `APP_KEY`: rotating it (a routine, documented Laravel operation) would leave every encrypted value unreadable, and a compromised `APP_KEY` would expose session/cookie encryption **and** all field-level ciphertext at once.
>
> If you knowingly want the derivation, set `derive_keys_from_app_key` to `true`. It is never the default.

Generate a 32-byte encryption key (base64-encoded):

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Generate a 32-byte hash key (hex-encoded or base64):

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Add both to your `.env`:

```env
SECURE_FIELDS_KEY=<output of first command>
SECURE_FIELDS_HASH_KEY=<output of second command>
```

**Minimum requirements:**
- `SECURE_FIELDS_KEY`: 32 bytes, base64-encoded
- `SECURE_FIELDS_HASH_KEY`: minimum 32 characters, used verbatim as the HMAC key

Both are validated the first time the package encrypts, hashes or decrypts something,
not at boot: an application that never touches a secure field still starts.

## Quick Start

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

> **Important:** Use `TEXT` columns for encrypted fields: encrypted payloads are larger than plaintext (about 1.8 times, plus a fixed overhead). On MySQL a `TEXT` column holds 65,535 bytes, which caps the plaintext at about 36 KB; use `MEDIUMTEXT` or `LONGTEXT` for larger values. Add `nullable()` only when the field is genuinely optional in your domain. The cast handles `null` values correctly in both cases.

> **Do not add a set mutator to an encrypted field.** Eloquent applies a set mutator
> (`Attribute::make(set: ...)` or `setEmailAttribute()`) instead of the cast, so the value would
> be written in clear. The package refuses the assignment with a `SecureFieldsException`. It cannot
> see a mutator on *another* attribute that writes the encrypted column directly, so never do that
> either: transform the value before assigning it.

### 3. Use it naturally

```php
// Create: automatically encrypted
$user = User::create([
    'email' => 'john@example.com',
    'phone' => '+1234567890',
    'ssn'   => '123-45-6789',
    'metadata' => ['plan' => 'premium', 'preferences' => ['dark_mode' => true]],
]);

// Read: automatically decrypted
echo $user->email; // "john@example.com"

// The database stores encrypted ciphertext, never plaintext
```

## Searchable Encrypted Fields

Search encrypted fields without exposing plaintext:

```php
// Exact-match search on encrypted field
$user = User::secureWhere('email', 'john@example.com')->first();

// Chain with other queries
$users = User::secureWhere('phone', '+1234567890')
    ->where('active', true)
    ->get();
```

The package stores a deterministic HMAC-SHA256 hash alongside the encrypted value, enabling exact-match queries while the actual data remains encrypted.

### How it works

1. On assignment: the cast encrypts the value and `HMAC-SHA256(plaintext)` is written to a `{field}_hash` column, so `save()`, `saveQuietly()` and saves inside `withoutEvents()` all keep it current. Setting the field to `null` sets the hash to `null`.
2. On search: hashes the search term and queries the hash column
3. The hash is one-way: it cannot be reversed to obtain the plaintext

Override `getSearchIndexColumn()` on your model if your schema names those columns differently.

### Search normalization

Before hashing, a value goes through `mb_strtolower(trim($value), 'UTF-8')`, on write and on search alike. These three searches are equivalent and will find the same record:

```php
User::secureWhere('email', 'John@Example.COM')
User::secureWhere('email', '  john@example.com  ')
User::secureWhere('email', 'john@example.com')
```

That is the whole rule, and it is narrower than it looks:

- `trim()` removes spaces, tabs, line breaks, NUL and vertical tabs, but not a non-breaking space (U+00A0) or other Unicode spaces.
- Lowercasing uses Unicode's default mapping, so `ÉLODIE` matches `élodie`. It is not locale-aware (Turkish `İ` does not become `i`) and is not full case folding (`STRASSE` does not match `straße`).
- No Unicode normalisation is applied: `é` typed as one code point (NFC) and as `e` plus a combining accent (NFD) hash differently.

Normalise values in your application before assigning them if your data can contain any of these.

## Field Masking

Encrypted fields are **hidden by default** from `toArray()` and `toJson()` to prevent accidental exposure. `toMaskedArray()` makes them visible with masking applied:

```php
$user->masked('phone');       // "*******7890"
$user->masked('ssn');         // "*******6789"
$user->masked('phone', 2);    // "*********90"
$user->masked('phone', 0);    // "***********" (fully masked)
$user->masked('phone', -2);   // throws SecureFieldsException

// Returns all model fields with secure fields replaced by masked values
$user->toMaskedArray();       // ['id' => 1, 'phone' => '*******7890', ...]
```

A `SecureJson` field has no string to mask, so `toMaskedArray()` leaves it out entirely, as
`toArray()` does.

Both arguments default to `masking.visible_end` and `masking.character` from the config
file, so changing them there changes `masked()` and `toMaskedArray()` alike. Pass either
argument to override the configured value for one call:

```php
$user->masked('phone', visibleEnd: 4, maskChar: '#'); // "#######7890"
```

## Encrypted JSON Fields

Encrypt entire JSON structures:

```php
protected $casts = [
    'metadata' => SecureJson::class,
];

// Works like a normal JSON cast, but encrypted at rest
$user->metadata = ['api_key' => 'sk_live_...', 'tokens' => 42];
$user->save();

echo $user->metadata['api_key']; // "sk_live_..."
```

The value must encode to a JSON object or array. A scalar (`'hello'`, `42`, `true`) is refused
with a `SecureFieldsException`: cast a single value to `SecureField` instead.

## Key Rotation

The rotation command re-encrypts every field value with the new key, once `SECURE_FIELDS_KEY` already points to it. It reads the table on the model's own connection and ignores global scopes, so soft-deleted rows and rows of every tenant are rotated too.

> **Rotation is not zero-downtime.** The package reads with a single key and stores no key
> identifier in the payload. From the moment `SECURE_FIELDS_KEY` points to the new key until the
> command has finished, reading a value that has not been rotated yet throws a
> `DecryptionException`. Run the rotation in a maintenance window, or keep the application from
> reading the affected models until it completes.

Writes during a rotation are safe. Each value is written back only if the row still holds the
payload the command read, so a value the application saves while its chunk is in flight is kept
as the application wrote it, never replaced by the old value re-encrypted. The command reports how
many records it left that way; re-run it if any of them may have been written with the old key.

### Rotation workflow

1. Generate a new key: `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`
2. Update `SECURE_FIELDS_KEY` in `.env` to the new key
3. Run the rotation command with the **old** key
4. Verify data integrity
5. Remove the old key from any backups or records

### Running the rotation

The old key is read via a **secure interactive prompt** that does not appear in process listings or shell history:

```bash
# Interactive prompt (recommended: key never appears in shell history)
php artisan secure-fields:rotate "App\Models\User"
# > Enter the old encryption key (base64): [hidden input]

# Or pass via --old-key for automated scripts
# WARNING: --old-key is visible in `ps aux` and shell history
php artisan secure-fields:rotate "App\Models\User" --old-key=BASE64_OLD_KEY

# Preview without persisting
php artisan secure-fields:rotate "App\Models\User" --dry-run

# Rotate specific fields
php artisan secure-fields:rotate "App\Models\User" \
    --fields=email \
    --fields=phone \
    --chunk=1000
```

> **Security note:** For automated pipelines, prefer passing the old key via an environment variable read inside a wrapper script rather than as a CLI argument:
> ```bash
> OLD_KEY=$(vault kv get -field=old_key secret/secure-fields)
> php artisan secure-fields:rotate "App\Models\User" --old-key="$OLD_KEY"
> ```

### Interrupted rotations

The command is idempotent. Every value is tried against the current key before the old
one, and a value that already reads is left untouched. A run that dies halfway (timeout,
deployment, lost connection) is resumed by running the same command again. There is no
state to repair and no record to reconcile by hand.

A value that neither key can read is corrupt. The command stops there, writes nothing for
the batch it stopped in, and names the affected key in the application log. Repair the
record and re-run. Pass `--continue-on-error` to rotate everything else and leave the
unreadable values in place; the command still exits non-zero.

### Hash key rotation

The `SECURE_FIELDS_HASH_KEY` is **separate** from the encryption key and used only for HMAC blind indexes. If you need to rotate the hash key:

1. Changing `SECURE_FIELDS_HASH_KEY` will invalidate all existing blind indexes: `secureWhere()` queries will return no results for existing records until indexes are rebuilt.
2. There is no command that rebuilds the indexes: a record is re-indexed when its searchable fields are re-assigned and saved, so rotate the hash key only during a maintenance window in which you can do that.

## Serialization Protection

Encrypted fields are automatically hidden from `toArray()` and `toJson()` to prevent accidental exposure in API responses or logs:

```php
$user->toArray();        // email, phone, ssn are excluded
$user->toSecureArray();  // same: always excludes all encrypted fields
$user->toMaskedArray();  // masked encrypted strings, encrypted JSON left out
```

## Audit Logging

The package can record when an encrypted attribute is read through its casts, giving you an access trail of who read which field, and when.

### Configuration

```env
SECURE_FIELDS_AUDIT=true
SECURE_FIELDS_AUDIT_DRIVER=database   # 'database' or 'log'
SECURE_FIELDS_AUDIT_CHANNEL=stack     # Laravel log channel (for 'log' driver)
```

### What is logged

| Event | Trigger | Recorded fields |
|---|---|---|
| `decrypt` | Reading an encrypted attribute | `model_type`, `model_id`, `field`, `user_id`, `action`, `ip_address`, `user_agent` |
| `key_rotation` | `secure-fields:rotate` completes | `model_type`, `field` (`*`), `user_id`, `action`, `ip_address`, `user_agent`, `metadata` (`records_processed`) |

These are the columns of the `secure_field_audit_logs` table. The `log` driver writes the same events to the configured channel with different context keys. Both name the model class under `model` instead of `model_type`, and neither carries `user_agent`. A `decrypt` entry carries `model_id`, `field`, `user_id`, `action` and `ip_address`; a `key_rotation` entry carries only `model`, `ip_address` and `records_processed` (at the top level, not under `metadata`), without `field`, `user_id` or `action`. The table stores `ip_address` and `user_agent` in clear: they are personal data in their own right, and the application hosting the package must define how long they are kept.

### Deduplication

Within a single request or queue job, the same `(model, id, field)` combination is logged **at most once**, regardless of how many times the attribute is accessed. This prevents log flooding when iterating over collections.

### Database driver

With `SECURE_FIELDS_AUDIT_DRIVER=database`, audit rows are **buffered in memory and written in batched INSERTs** of 50 rows, not one INSERT per access. A request that reads fewer than 1,000 encrypted values writes nothing until it terminates, which keeps the hot path free of synchronous database writes.

The buffer is written:

1. when the application terminates, at the end of each request;
2. after each queue job run by a worker, whether it was processed, failed, or failed and was
   released for a retry (a `sync` job belongs to the request that dispatched it, and does not
   trigger a write);
3. as soon as it holds 1,000 rows.

A write that falls inside
an open database transaction on the audit table's connection is postponed until a write happens
outside one, at the latest when the application terminates, so an application transaction that
rolls back does not take the audit rows with it. Within one request or job the deduplication keys
are kept in memory, one per distinct `(model, id, field)` read. If a write fails, the failure and
the number of rows lost are reported as an `error` on the configured audit channel: it is never
swallowed. A process killed mid-request still loses its buffered rows, so treat the
trail as an access record rather than a transactional one.

The audit table must be published and migrated before enabling the database driver:

```bash
php artisan vendor:publish --tag=secure-fields-migrations
php artisan migrate
```

### Worker mode (Octane, FrankenPHP, Swoole, RoadRunner)

`AuditLogger` is bound as `scoped()`, so any runner that clears scoped bindings between
requests (which is what Laravel Octane does) hands each request a fresh logger.

**The guarantee does not rest on that.** Laravel itself clears scoped bindings in exactly one
place, between queue jobs; the HTTP kernel never does, and neither does `Application::terminate()`.
Under a hand-written worker script (`frankenphp_handle_request()` without Octane) the container
keeps whatever it already resolved, and a package that relied on the binding lifetime alone would
carry state from one request into the next.

So this package resets its own per-request state instead of depending on the runner: the
deduplication cache and the pending batch are cleared when the application terminates and when a
queue job ends. The flush acts on the logger of the container serving the request, which under
Octane is the request's clone of the application, not the application booted once. Neither
crosses a request or job boundary under Octane, a queue worker or a bare worker loop, and the
test suite exercises each, including a request served from a cloned application.

Nothing else on the logger is request-bound: the IP address and user agent are read at the moment
an event is recorded, never cached on the instance.

### Log driver

The `log` driver writes to a Laravel log channel with no additional database queries: a good default for high-throughput applications.

```env
SECURE_FIELDS_AUDIT=true
SECURE_FIELDS_AUDIT_DRIVER=log
SECURE_FIELDS_AUDIT_CHANNEL=daily
```

## Facade Usage

```php
use VimaTech\SecureFields\Facades\SecureFields;

// Encrypt/decrypt manually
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
    // Base64-encoded 32-byte encryption key.
    // REQUIRED: see "Generating Keys" section.
    // Without it, and without derive_keys_from_app_key, the package refuses to encrypt.
    'key' => env('SECURE_FIELDS_KEY'),

    // Derive both keys from APP_KEY when no dedicated key is set.
    // Off by default: it makes every stored value depend on APP_KEY.
    'derive_keys_from_app_key' => env('SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY', false),

    'hashing' => [
        // At least 32 characters, used verbatim as the HMAC key. REQUIRED.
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

## Environment Variables

```env
# Encryption key: 32 bytes, base64-encoded (REQUIRED)
SECURE_FIELDS_KEY=

# Hash key for blind indexes: minimum 32 characters (REQUIRED)
SECURE_FIELDS_HASH_KEY=

# Opt in to deriving both keys from APP_KEY instead of setting them.
# Leave false unless you accept that rotating APP_KEY destroys your data.
SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY=false

# Audit logging
SECURE_FIELDS_AUDIT=false
SECURE_FIELDS_AUDIT_DRIVER=log
SECURE_FIELDS_AUDIT_CHANNEL=stack
```

## Complete Example

```php
use VimaTech\SecureFields\Casts\SecureField;
use VimaTech\SecureFields\Casts\SecureJson;
use VimaTech\SecureFields\Traits\HasSecureFields;

// 1. Define your model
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

// 2. Use it naturally
$user = User::create([
    'email'    => 'john@example.com',
    'phone'    => '+1234567890',
    'ssn'      => '123-45-6789',
    'metadata' => ['plan' => 'premium'],
]);

$user->email;           // "john@example.com" (decrypted)
$user->masked('phone'); // "*******7890"
$user->masked('ssn');   // "*******6789"

// 3. Search encrypted fields
User::secureWhere('email', 'john@example.com')->first();
User::secureWhere('email', 'JOHN@EXAMPLE.COM')->first(); // same result: case-insensitive

// 4. Serialization is safe by default
$user->toArray();       // email, phone, ssn excluded
$user->toMaskedArray(); // ['id' => 1, 'email' => '************.com', ...]
```

## Security Notes

### Encryption

- Uses **AES-256-GCM**: authenticated encryption providing confidentiality and integrity
- The ciphertext is **not bound to its row or column** (no associated data): a payload copied from one row or field to another under the same key decrypts without error. Integrity covers a value being altered, not a value being moved
- Every encryption generates a **unique random 12-byte IV**: no IV reuse
- **16-byte authentication tags** protect against tampering
- Deriving keys from `APP_KEY` via **HKDF** is available but off by default, and must be opted into

### Key Management

- Always set **dedicated** `SECURE_FIELDS_KEY` and `SECURE_FIELDS_HASH_KEY` values
- Deriving from `APP_KEY` couples your session/cookie security to your field encryption: a compromised `APP_KEY` exposes both, and rotating it makes every encrypted value unreadable
- Store keys in a secrets manager (AWS Secrets Manager, HashiCorp Vault, etc.) rather than `.env` files for production

### Searchable Fields

- Uses **HMAC-SHA256** with a separate key for blind indexes
- Hash indexes enable **exact-match only**: no partial search, no LIKE queries
- The hash is **deterministic** but **one-way**: cannot be reversed to plaintext
- `SecureFields::verifyHash()` compares in constant time; `secureWhere()` is an ordinary SQL equality on the hash column
- Search values are lowercased and trimmed before hashing, without Unicode normalisation (see *Search normalization*)

### Best Practices

- Use a dedicated `SECURE_FIELDS_KEY` separate from `APP_KEY`
- Use a dedicated `SECURE_FIELDS_HASH_KEY` for search indexes
- Rotate encryption keys periodically
- Enable audit logging in production (`SECURE_FIELDS_AUDIT=true`)
- Use `TEXT` columns: encrypted data is larger than plaintext
- Add `nullable()` only when the field is genuinely optional in your domain
- Never log decrypted sensitive values
- Configure `TrustProxies` middleware for accurate IP logging in audit records

## Philosophy

Laravel Secure Fields is intentionally focused.

The package manages:
- **Encryption** at the field level
- **Searchability** via blind indexes
- **Key rotation** tooling
- **Serialization safety**

Design principles:
- Backend-only, UI agnostic
- Security-first defaults
- Laravel-native API
- Minimal configuration required
- Clean and testable

It does not aim to become a permissions framework, a full-disk encryption system, or a key management service.

## Testing

```bash
composer test
```

Run static analysis:

```bash
composer analyse
```

Format code:

```bash
composer format
```

## Contributing

Contributions are welcome.

Please ensure:
- Tests pass (`composer test`)
- PHPStan passes (`composer analyse`)
- Code style is formatted with Pint (`composer format`)

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review our [Security Policy](SECURITY.md) for reporting vulnerabilities.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-secure-fields), Laravel SaaS architect.
