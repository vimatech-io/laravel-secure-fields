# Searching encrypted fields

How exact-match search works on encrypted fields, and what counts as a match.

```php
// Exact match on an encrypted field
$user = User::secureWhere('email', 'john@example.com')->first();

// Chain it with other conditions
$users = User::secureWhere('phone', '+1234567890')
    ->where('active', true)
    ->get();
```

Next to each encrypted value, the package stores a deterministic HMAC-SHA256 hash. This is the blind index. It is one-way, so it cannot be turned back into the value. It uses `SECURE_FIELDS_HASH_KEY`, a key separate from the encryption key.

- When you assign a searchable field, the cast encrypts the value and writes the hash to the `{field}_hash` column.
- `save()`, `saveQuietly()` and saves inside `withoutEvents()` all keep the hash current.
- Setting the field to `null` sets the hash to `null`.
- When you search, the package hashes your term and compares it with that column. The data stays encrypted.
- Search is exact match only: no partial search, no `LIKE`.

If your columns are named differently, override `getSearchIndexColumn()` on your model.

## What counts as a match

Before hashing, a value goes through `mb_strtolower(trim($value), 'UTF-8')`, on write and on search. These three searches find the same record:

```php
User::secureWhere('email', 'John@Example.COM')
User::secureWhere('email', '  john@example.com  ')
User::secureWhere('email', 'john@example.com')
```

That is the whole rule, and it is narrower than it looks:

- `trim()` removes spaces, tabs, line breaks, NUL and vertical tabs. It does not remove a non-breaking space (U+00A0) or other Unicode spaces.
- Lowercasing uses Unicode's default mapping, so `ÉLODIE` matches `élodie`. It is not locale-aware (Turkish `İ` does not become `i`). It is not full case folding either (`STRASSE` does not match `straße`).
- There is no Unicode normalisation. `é` as one code point (NFC) and as `e` plus a combining accent (NFD) hash differently.

If your data can contain any of these, normalise values in your app before you assign them.

## Changing the hash key

If you change `SECURE_FIELDS_HASH_KEY`, every existing blind index becomes invalid. See [Key rotation](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/key-rotation.md#rotating-the-hash-key).

## Comparing a hash by hand

`SecureFields::verifyHash()` compares in constant time. `secureWhere()` is a plain SQL equality on the hash column. See [Facade](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/facade.md).
