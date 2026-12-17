# Keys

How to generate, store and configure the two keys Laravel Secure Fields needs.

You need two keys:

- `SECURE_FIELDS_KEY` encrypts and decrypts every field.
- `SECURE_FIELDS_HASH_KEY` builds the search index. You need it only when a model has searchable fields, as soon as you assign or search one.

If the key an operation needs is missing, the package refuses to run. The keys are checked the first time the package encrypts, hashes or decrypts something, not at boot. An app that never touches a secure field still starts.

## Generate the keys

Encryption key (32 bytes, base64):

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Hash key (at least 32 characters, hex works):

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Add both to your `.env`:

```env
SECURE_FIELDS_KEY=<output of the first command>
SECURE_FIELDS_HASH_KEY=<output of the second command>
```

## Store them well

- Use dedicated keys, separate from `APP_KEY`.
- In production, keep keys in a secrets manager (AWS Secrets Manager, HashiCorp Vault) rather than in `.env` files.

## Why there is no fallback to APP_KEY

The package does not derive keys from `APP_KEY` unless you ask for it. A fallback would tie your data to `APP_KEY`. Rotating it, a routine Laravel task, would make every encrypted value unreadable. A leaked `APP_KEY` would expose sessions, cookies and all field ciphertext at once.

If you still want the derivation, set `derive_keys_from_app_key` to `true`. Keys are then derived with HKDF. It is never the default.

## Rotate the keys

See [Key rotation](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/key-rotation.md).
