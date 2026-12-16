# Changelog

All notable changes to `vimatech/laravel-secure-fields` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- `composer.json`: the package `homepage` now points to `https://vimatech.io/open-source/`, and the author entry carries a `homepage` (`https://adelzemzemi.com/`). Packagist metadata only, no code change.
- The README and the `composer.json` description no longer call key rotation zero-downtime. The package reads with a single key and stores no key identifier, so between switching `SECURE_FIELDS_KEY` and the end of `secure-fields:rotate`, reading a value not yet rotated throws `DecryptionException`. The README now says so and recommends a maintenance window.
- The README no longer says searchable fields use constant-time comparison: `SecureFields::verifyHash()` does, `secureWhere()` is an ordinary SQL equality on the hash column.
- The README and `SECURITY.md` now state that the ciphertext is not bound to its row or column, so GCM's integrity covers an altered value but not one moved elsewhere under the same key. `SECURITY.md` also no longer says the keys are derived from `APP_KEY` whenever they are unset: since 2.0.0 that happens only with `derive_keys_from_app_key` enabled.
- On a model with searchable fields, the hash key (`SECURE_FIELDS_HASH_KEY`) is now needed when a searchable field is assigned, not when the model is saved, because the blind index is computed at assignment. A missing hash key therefore throws at the assignment, as a missing encryption key already did, and the field keeps its previous value and index: saving afterwards cannot store a new value next to the old index.
- `composer.json` requires `laravel/framework` instead of separate `illuminate/*` components. The package uses helpers such as `config()`, `app()`, `now()`, `config_path()` and `database_path()`, which only the framework ships. A Laravel application already has it, so nothing changes there; a project with only `illuminate/*` components could install the package and then fail at runtime, and is now refused at install.
- The README said the package refuses to encrypt when either key is missing. The hash key is only needed by searchable fields: a model without one encrypts with `SECURE_FIELDS_KEY` alone. The README now says which key each operation needs.
- The README described blind index search as case-insensitive and whitespace-trimmed without saying how far that goes. It now states the exact rule (`mb_strtolower(trim($value), 'UTF-8')`) and what it does not cover: Unicode normalisation, non-breaking spaces, locale-specific case and full case folding. It also warns that a MySQL `TEXT` column holds about 36 KB of plaintext once encrypted.

### Removed

- Laravel 11 support. Laravel 11 stopped receiving security fixes on 12 March 2026, and advisories published for the framework on 9 December 2026 cover every 11.x release with no fix to come: Composer 2.11 refuses to install any of them unless advisory blocking is turned off. An application on Laravel 11 resolves to the last release that declared it.

### Fixed

- `SecureField` cast any value to a string, so an array raised an `ErrorException` and an object without `__toString()` an `Error`, naming neither the model nor the field. It now accepts a scalar or a `Stringable` and refuses anything else with a `SecureFieldsException` naming both. `SecureJson` refuses a scalar at the same point, before a searchable field is hashed.
- `masking.visible_end` must be an integer and `masking.character`, `audit.driver` and `audit.log_channel` strings. Each was cast silently, so a wrong type gave a plausible but wrong result; it now raises Laravel's `InvalidArgumentException` naming the key.
- A `SecureField` or `SecureJson` field that also had a set mutator (`Attribute::make(set: ...)` or `set...Attribute()`) was stored in clear: Eloquent applies the mutator instead of the cast. Assigning such a field now throws a `SecureFieldsException` naming the model and the field, before anything is stored.
- A model declaring both `HasSecureFields` and `HasSearchableFields` failed to load with a fatal trait collision on `scopeSecureWhere()` and `updateSearchIndexes()`, which earlier changes on this branch had redefined in `HasSecureFields`. Each method is now defined once, in `HasSearchableFields`, and the two traits can be declared together as in 2.0.1.
- The blind index rebuilt the string to hash with its own rule rather than the cast's. On a searchable `SecureJson` field given an object without `__toString()` (a `stdClass`, a `JsonSerializable`), assignment failed with an `Error` although the cast could encrypt it. The index now hashes the string returned by the cast's own `plaintext()` method, which is also what the cast encrypts, so a change to that rule applies to both; existing indexes are unchanged.
- Under Laravel Octane, each request runs in a clone of the application, but the termination hook resolved the audit logger from the application booted at startup. Termination flushed that logger instead of the one the request had used, so the request's rows were only written when its logger was destroyed. The hook now resolves the logger from the container serving the request.
- `secure-fields:rotate` wrote each rotated value back by primary key alone. A value the application saved between the moment the command read a chunk and the moment it wrote it was overwritten with the old value re-encrypted, silently undoing the application's write. Each write now only applies if the row still holds the payload that was read; records changed in the meantime are left as written and counted in the command's output.
- A stored payload whose `iv`, `ciphertext` or `tag` was a JSON array or object raised an `ErrorException` (array to string conversion) instead of a `DecryptionException`. Reading it failed with the wrong exception, and `secure-fields:rotate` crashed on it even with `--continue-on-error`, rotating nothing and naming no record. Such a payload is now rejected as invalid like any other malformed value.
- `secure-fields:rotate` skipped every row hidden by a global scope: soft-deleted rows, and rows outside the current tenant on a tenant-scoped model. Those values stayed encrypted with the old key and became unreadable the day that key was retired, with the command reporting success. It now counts and rotates every row of the table. If you rotated a model with a global scope on an earlier version and still hold the old key, run the command again: values already readable with the current key are left untouched.
- `secure-fields:rotate` read a model on its own connection but wrote the rotated values through the default connection. For a model on any other connection the command either failed on a missing table or, worse, overwrote the row with the same primary key in the same-named table on the default connection. It now writes, and opens its transaction, on the model's connection.
- `toMaskedArray()` made every encrypted field visible, then masked only the string ones. A `SecureJson` field decrypts to an array, so it was returned in clear in the very output meant to hide it. A `SecureJson` field is now left out of `toMaskedArray()`, as it is from `toArray()`.
- Setting a searchable field to `null` left its previous blind index in place, so `secureWhere()` kept finding the record by a value it no longer held. The index is now cleared with the field.
- The blind index was maintained only from the `saving` model event, so `saveQuietly()`, `createQuietly()` and any save inside `withoutEvents()` wrote the new ciphertext and left the old index (or none). `secureWhere()` then matched the old value and missed the new one. On a model using `HasSecureFields`, the index is now written when the field is assigned, whichever way the model is saved. It is the only writer there: the saving event no longer touches the index on such a model, so a `$secureFieldValues` an application still fills cannot overwrite it with a stale value. Records saved quietly on an earlier version keep a stale index until their searchable fields are assigned and saved again.
- `HasSecureFields` kept a plaintext copy of every encrypted field in a protected property from assignment until the `saved` event. Serializing the model (queueing it, caching it, dumping it) before saving, after `saveQuietly()`, or after a failed save wrote that plaintext out. No plaintext copy is kept any more. `HasSearchableFields` used on its own still reads `$secureFieldValues`, which the application populates.
- A field listed in `$secureSearchable` without a `SecureField` or `SecureJson` cast was stored in clear and never indexed, and `secureWhere()` on it silently found nothing. Assigning such a field, or searching it with `secureWhere()`, now throws a `SecureFieldsException` naming the model and the field. The exception is thrown before the value reaches the model, so catching it and saving cannot write the value in clear. A model that was configured this way stops working where it touches that field until the cast is added or the field is removed from `$secureSearchable`: the values it already stored in clear stay in clear, and adding the cast makes them unreadable until they are re-assigned and saved.
- `SecureJson` accepted a scalar (a string, a number, a boolean) on write and stored it, then threw a `TypeError` on every read of that row. It now refuses the value on write with a `SecureFieldsException` naming the model and field. A scalar already stored by an earlier release raises a `SecureFieldsException` on read, instead of a `TypeError`, saying how to recover the value.
- The database audit driver wrote its whole buffer in a single multi-row INSERT with ten bindings per row. Past the database's placeholder limit the statement failed and every buffered row of the request was lost at once. Rows are now written in INSERTs of 50 (500 placeholders, under the lowest limit a supported database can have: 999 on SQLite builds older than 3.32), and a failure loses only the batch that failed, with the count reported.
- The audit buffer grew without bound until the application terminated, so a long-running command held every decryption event in memory. It is now written as soon as it reaches 1,000 rows. That write never happens inside an open transaction on the audit table's connection: it waits until a write happens outside one, at the latest at termination, so an application transaction that rolls back cannot take the audit rows with it. Deduplication is not reset by these writes, so a value read twice in one request is still logged once; its keys (one per distinct model, id and field) stay in memory until the request or job ends.
- The audit logger relied on the end of the request, which a queue worker never reaches between jobs: only the destruction of the scoped logger, when the worker drops scoped instances before the next job, wrote the rows and reset the deduplication. The buffer is now written, and the deduplication reset, when a job is processed, fails, or throws before a retry (`JobProcessed`, `JobFailed`, `JobExceptionOccurred`). A job run by the `sync` driver (or a driver built on it, such as `deferred`) is part of the request that dispatched it and does not end the unit: deduplication still spans the whole request. Any other job that ends inside an open transaction keeps its rows buffered until that transaction is over.

### Upgrading from 2.0

Each change below can raise an exception or change an output where 2.0.x did not. Check the ones
that apply to your models before upgrading.

- **A searchable field without a secure cast throws.** Assigning, or calling `secureWhere()` on, a
  field listed in `$secureSearchable` that is not cast to `SecureField` or `SecureJson` raises a
  `SecureFieldsException`. Add the cast or remove the field from `$secureSearchable`.
- **A set mutator on an encrypted field throws.** `Attribute::make(set: ...)` or a
  `set...Attribute()` method on a `SecureField` or `SecureJson` field made Eloquent store the value
  in clear; assigning it now raises a `SecureFieldsException`. Move the transformation before the
  assignment.
- **`SecureJson` refuses scalars on write.** A string, a number or a boolean raises a
  `SecureFieldsException`, including a JSON string such as `'{"a":1}'`: pass the decoded array. A
  scalar already stored raises a `SecureFieldsException` on read instead of a `TypeError`.
- **`SecureField` refuses values without a string form.** An array, or an object without
  `__toString()`, raises a `SecureFieldsException` instead of an `ErrorException` or an `Error`.
- **The hash key is needed when a searchable field is assigned**, not when the model is saved.
  Without `SECURE_FIELDS_HASH_KEY` the assignment throws and leaves the field unchanged.
- **Typed configuration.** `masking.visible_end` must be an integer, and `masking.character`,
  `audit.driver` and `audit.log_channel` strings; another type raises an `InvalidArgumentException`.
- **`toMaskedArray()` leaves out `SecureJson` fields.** Their keys are absent from the array, as
  they are from `toArray()`; they used to be returned decrypted.
- **`HasSecureFields` no longer fills `$secureFieldValues`.** A subclass or observer reading it
  gets an empty array. On a model using `HasSecureFields` (alone or together with
  `HasSearchableFields`) the blind index is written when a searchable field is assigned, and the
  saving event no longer writes it, whatever `$secureFieldValues` holds. A model using
  `HasSearchableFields` alone still indexes from `$secureFieldValues` on saving.
- **Records saved quietly on 2.0.x may carry a stale index.** `saveQuietly()`, `createQuietly()`
  and saves inside `withoutEvents()` did not update it. Re-assign and save their searchable fields
  to rebuild it.
- **`secure-fields:rotate` covers more rows and skips changed ones.** It now counts and rotates
  rows hidden by global scopes (soft-deleted, other tenants), so the announced total can be
  higher. A record the application changes while its chunk is in flight is left as written and
  reported on a `Records changed by the application during the run` line, with exit code 0;
  re-run the command if any of them may still use the old key.
- **The database audit driver writes earlier.** Rows are written after each queue job run by a
  worker and as soon as 1,000 are buffered, not only when the request ends; a write that would fall
  inside an open transaction waits until it can happen outside one.
- **Laravel 11 is no longer supported.** See *Removed*.

## [2.0.1] - 2026-10-05

### Changed

- The messages of `SecureFieldsException::missingEncryptionKey()` and `missingHashKey()` (thrown when no dedicated key is configured), and two lines of `secure-fields:rotate` output (after a failed batch, and the count of unreadable values), change their punctuation. Behaviour, exception classes and exit codes are unchanged; only code or scripts comparing the exact text are affected.

## [2.0.0] - 2026-09-01

### Changed

- **Breaking.** The package refuses to encrypt or hash when no dedicated key is configured. It previously derived one from `APP_KEY` without saying so, so an application could run for months believing it had key separation while every stored value silently depended on `APP_KEY`, and rotating `APP_KEY` (a routine, documented Laravel operation) made that data unreadable. Set `SECURE_FIELDS_KEY` and `SECURE_FIELDS_HASH_KEY`, or opt back into derivation with `derive_keys_from_app_key`. See *Upgrading from 1.x*.
- **Breaking.** `AuditLogger::logDecryption()` takes `int|string|null $userId` instead of `?int`, so applications whose users have UUID or ULID keys can be audited. Anything implementing the interface must widen that parameter.
- The published audit migration stores `model_id` and `user_id` as `string(64)` rather than `unsignedBigInteger`, so models without auto-incrementing keys can be audited. Existing installations keep the table they migrated; alter those two columns only if you need non-integer keys.
- Exception messages now say what to do rather than only what failed, and a decryption failure names the model and field that failed instead of reporting a bare `Decryption failed.`
- The audit migration is published with `publishesMigrations()`, so the date in its filename is replaced with the time you publish it rather than shipping as a fixed `2024_01_01`. A fixed date sorts ahead of every migration a current application has written, which put the package's table first in the run order. This requires `migrations.update_date_on_publish` in your `config/database.php`; applications upgraded from Laravel 10 may not have that key, and without it the old fixed date is kept.
- The audit logger no longer keeps request-bound state. The IP address and user agent are read when an event is recorded rather than cached when the logger is built, so an instance that outlives a request cannot stamp a later request's rows with the first request's address.
- The audit logger clears its deduplication cache and pending batch on termination instead of relying on `scoped()` bindings being dropped between requests. Laravel clears those in one place only (between queue jobs), so a worker loop written without Octane kept them. `DatabaseAuditLogger::flush()` is public for that reason, and calling it twice writes nothing twice.
- The termination hook is registered once for the lifetime of the application rather than once per logger. Laravel only clears terminating callbacks when the container is flushed, so the previous per-instance registration grew by one callback, and retained one logger, for every request a worker process served.
- `masked()` now defaults to the configured `masking.visible_end` and `masking.character` instead of hardcoded `4` and `*`. The config governed `toMaskedArray()` only, so half the masking API ignored it. Passing either argument explicitly still overrides the configured value.
- A `SECURE_FIELDS_HASH_KEY` shorter than 32 characters was reported with the AES key's message, which pointed at the wrong environment variable. It now has its own.

### Added

- `derive_keys_from_app_key` (env `SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY`), off by default. Deriving both keys from `APP_KEY` is still supported, but it is now a choice rather than what happens when you configure nothing.

### Upgrading from 1.x

**Do not re-publish the migration if you have already run it.** Publishing again now writes a
second file, dated at the time you publish, that creates a table you already have; `migrate`
then fails on it. Only publish the migration on an installation that has never published it.
Nothing changes for an installation that simply upgrades without re-publishing.

If both `SECURE_FIELDS_KEY` and `SECURE_FIELDS_HASH_KEY` are already set, there is nothing to do.

If you relied on the `APP_KEY` fallback, **do not simply set a new key**: every value you have stored was encrypted with the derived one and would become unreadable. Pick one of:

1. **Keep the derivation, explicitly.** Set `SECURE_FIELDS_DERIVE_KEYS_FROM_APP_KEY=true`. Nothing else changes, and your data stays readable. The coupling to `APP_KEY` remains: rotating `APP_KEY` still destroys the data.

2. **Pin the derived encryption key, then move off it.** Compute it once:

   ```php
   base64_encode(hash_hkdf('sha256', base64_decode(substr(config('app.key'), 7)), 32, 'secure-fields-encryption'))
   ```

   Set the result as `SECURE_FIELDS_KEY`. Existing values stay readable, and `APP_KEY` can then be rotated safely. Move to a freshly generated key afterwards with `secure-fields:rotate`.

The hash key has no equivalent of step 2: the derived value is 32 raw bytes used verbatim as the HMAC key, so it cannot be written into a `.env` value. Either keep `derive_keys_from_app_key` enabled, or set a dedicated `SECURE_FIELDS_HASH_KEY` and rebuild every blind index: a different hash key invalidates all of them, and `secureWhere()` stops matching until each record is read and its searchable fields re-assigned and saved. If you want to pin the derived hash key instead, decode it inside your published config file rather than through the environment.

## [1.1.0] - 2026-09-01

### Added

- `secure-fields:rotate` is idempotent. Each value is tried against the current key first and left alone when it already reads, so an interrupted rotation resumes by re-running the same command with no state to repair.
- `secure-fields:rotate --continue-on-error` skips values that neither key can read. Without it the command now stops at the first such value.

### Fixed

- A failed audit log flush is now reported as an `error` on the configured audit channel instead of being swallowed. A trail that empties without saying so is worse than no trail.
- Buffered audit rows are flushed on application termination rather than only in `__destruct()`. Rows were being written after the database connection had already gone, so decryption events could be lost silently on every request.

### Removed

- Config keys `cipher`, `hashing.algorithm`, `rotation.chunk_size`, `rotation.queue` and `rotation.connection`. None of them was ever read: the cipher and hash algorithm are fixed in code, the rotation chunk size comes from `--chunk`, and no queued rotation exists. If you published the config file your copy still holds them. They never drove anything, and deleting them from your copy changes no behaviour.

### Changed

- `secure-fields:rotate` stops instead of continuing when a value can be read with neither key, and writes nothing for the batch it stopped in. It previously logged the record, carried on, and returned a failure exit code at the very end. Pass `--continue-on-error` for the old behaviour.
- `secure-fields:rotate` reports rotated and already-current counts separately, and the audit entry records the number of values actually re-encrypted rather than the number of records read.
- The list of secure fields is resolved in one place, `Support\SecureFieldResolver`. `HasSecureFields` and `secure-fields:rotate` each carried their own copy of the rule and had already drifted apart.

## [1.0.4] - 2026-09-01

### Fixed

- Masking no longer reveals the value when `visibleEnd` is negative. `masked()` and `toMaskedArray()` now throw `SecureFieldsException` instead of shifting the visible window forward.

### Changed

- `masked()` and `toMaskedArray()` share a single masking implementation.
- `SECURITY.md` now states the stored payload format, the AES and HMAC key derivation, and the blind index formula, for forensics and manual recovery.

## [1.0.3] - 2026-06-26

### Changed

- Unify CI into a single workflow; add `.gitattributes` (`export-ignore`) and Packagist version/downloads badges.

## [1.0.2] - 2026-06-06

### Added

- Laravel 13 support.

## [1.0.1] - 2026-06-05

### Changed

- Rename the package to `vimatech/laravel-secure-fields` on Packagist.

## [1.0.0] - 2026-06-05

### Added

- AES-256-GCM encrypted Eloquent casts (`SecureField`, `SecureJson`)
- Searchable encrypted fields via HMAC-SHA256 blind indexes
- `HasSecureFields` trait with automatic hidden serialization
- Field masking support (`masked()`, `toMaskedArray()`)
- Key rotation artisan command with dry-run and batch processing
- Audit logging (database and log channel drivers)
- Config file with full customization
- Facade for manual encrypt/decrypt/hash operations
- PHPStan level max compliance
- Pest test suite
- GitHub Actions CI

[Unreleased]: https://github.com/vimatech-io/laravel-secure-fields/compare/v2.0.1...HEAD
[2.0.1]: https://github.com/vimatech-io/laravel-secure-fields/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/vimatech-io/laravel-secure-fields/compare/v1.0.4...v2.0.0
[1.0.4]: https://github.com/vimatech-io/laravel-secure-fields/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/vimatech-io/laravel-secure-fields/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/vimatech-io/laravel-secure-fields/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/vimatech-io/laravel-secure-fields/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/vimatech-io/laravel-secure-fields/releases/tag/v1.0.0
