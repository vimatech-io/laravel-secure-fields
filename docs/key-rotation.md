# Key rotation

How to rotate the encryption key with `secure-fields:rotate`, and what to do when a run stops or finds a value it cannot read.

The command re-encrypts every field value with a new key. The model must use `HasSecureFields`. It reads the table on the model's own connection and ignores global scopes, so soft-deleted rows and rows of every tenant are rotated too.

> **Rotation is not zero-downtime.** The package reads with a single key and stores no key identifier in the payload. From the moment `SECURE_FIELDS_KEY` points to the new key until the command finishes, reading a value that is not rotated yet throws a `DecryptionException`. Run the rotation in a maintenance window, or keep the app from reading the affected models until it completes.

## Steps

1. Generate a new key: `php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`
2. Set `SECURE_FIELDS_KEY` in `.env` to the new key.
3. Run the command with the **old** key.
4. Check your data.
5. Keep the old key, stored safely, for as long as you may need to restore a backup taken before the rotation. Those backups can only be read with the old key. Destroy the old key only when no such backup is left.

## Running it

By default the command asks for the old key through a hidden prompt, so the key stays out of process listings and shell history:

```bash
# Hidden prompt (recommended)
php artisan secure-fields:rotate "App\Models\User"
# > Enter the old encryption key (base64): [hidden input]

# Preview without writing anything
php artisan secure-fields:rotate "App\Models\User" --dry-run

# Rotate specific fields, in chunks of 1000
php artisan secure-fields:rotate "App\Models\User" \
    --fields=email \
    --fields=phone \
    --chunk=1000
```

The command asks for confirmation before it writes. Add `--force` to skip that question in a script. The default chunk size is 500.

## In a script

You can pass the old key with `--old-key`. The key then shows up in `ps aux` while the command runs, and in your shell history if you type it. Read it from a secrets manager inside a wrapper script:

```bash
OLD_KEY=$(vault kv get -field=old_key secret/secure-fields)
php artisan secure-fields:rotate "App\Models\User" --old-key="$OLD_KEY" --force
```

## Writes during a rotation

Writes during a rotation are safe. Each value is written back only if the row still holds the payload the command read. If your app saves a value while its chunk is in flight, your write is kept. It is never replaced by the old value re-encrypted.

The command reports how many records it left that way, on a `Records changed by the application during the run` line, and exits with code 0. Re-run it if any of them may have been written with the old key.

## Interrupted rotations

The command is idempotent. It tries each value against the current key first and leaves it alone if it already reads. If a run stops halfway (timeout, deployment, lost connection), run the same command again. There is nothing to repair by hand.

## Values that cannot be read

A value that neither key can read is corrupt. The command stops there, writes nothing for the batch it stopped in, and names the affected key in the application log. Repair the record and run the command again.

With `--continue-on-error`, the command rotates everything else and leaves the unreadable values in place. It still exits non-zero.

## Rotating the hash key

`SECURE_FIELDS_HASH_KEY` is separate from the encryption key. It is used only for blind indexes. If you change it:

1. Every existing blind index becomes invalid. `secureWhere()` returns nothing for existing records until their indexes are rebuilt.
2. No command rebuilds them. A record is re-indexed when you re-assign its searchable fields and save it.

Rotate the hash key only in a maintenance window where you can do that.
