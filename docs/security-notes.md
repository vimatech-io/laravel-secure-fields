# Security notes

What the package guarantees about encryption, blind indexes and keys, and what it does not.

It is backend only. It is not a permissions system, a full-disk encryption tool or a key management service.

## Encryption

- **AES-256-GCM** is authenticated encryption. You get confidentiality and integrity.
- Each encryption uses a **new random 12-byte IV**. No IV is reused.
- A **16-byte authentication tag** detects tampering.
- The ciphertext is **not bound to its row or column** (no associated data). A payload copied from one row or field to another under the same key decrypts without error. Integrity covers a value being altered, not a value being moved.
- Deriving keys from `APP_KEY` with **HKDF** is available. It is off by default and you must opt in.

## Key management

- Set **dedicated** `SECURE_FIELDS_KEY` and `SECURE_FIELDS_HASH_KEY` values, separate from `APP_KEY`.
- Deriving from `APP_KEY` couples your session and cookie security to your field encryption. A leaked `APP_KEY` exposes both, and rotating it makes every encrypted value unreadable.
- In production, keep keys in a secrets manager rather than `.env` files.

## Searchable fields

- Blind indexes use **HMAC-SHA256** with a separate key.
- Indexes allow **exact match only**: no partial search, no `LIKE`. There is no homomorphic encryption.
- The hash is **deterministic** and **one-way**.
- `SecureFields::verifyHash()` compares in constant time. `secureWhere()` is a plain SQL equality on the hash column.
- Search values are lowercased and trimmed before hashing, with no Unicode normalisation (see [Searching](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/searching.md)).

## Good practice

- Enable audit logging in production (`SECURE_FIELDS_AUDIT=true`).
- Never log decrypted sensitive values.
- To report a vulnerability, follow the [security policy](https://github.com/vimatech-io/laravel-secure-fields/blob/main/SECURITY.md).
