# Audit logging

How to record each read of an encrypted attribute: who read which field, and when.

Audit logging is off by default.

```env
SECURE_FIELDS_AUDIT=true
SECURE_FIELDS_AUDIT_DRIVER=database   # 'database' or 'log'
SECURE_FIELDS_AUDIT_CHANNEL=stack     # Laravel log channel, for the 'log' driver
```

## What is logged

| Event | Trigger | Recorded fields |
|---|---|---|
| `decrypt` | Reading an encrypted attribute | `model_type`, `model_id`, `field`, `user_id`, `action`, `ip_address`, `user_agent` |
| `key_rotation` | `secure-fields:rotate` completes | `model_type`, `field` (`*`), `user_id`, `action`, `ip_address`, `user_agent`, `metadata` (`records_processed`) |

These are the columns of the `secure_field_audit_logs` table.

The table stores `ip_address` and `user_agent` in clear. They are personal data. Your application decides how long to keep them. Configure the `TrustProxies` middleware so records get the right IP address.

Within one request or queue job, a given `(model, id, field)` is logged at most once, however often you read it. Iterating over a collection does not flood the log.

## Database driver

Publish and run the audit migration before you enable this driver:

```bash
php artisan vendor:publish --tag=secure-fields-migrations
php artisan migrate
```

Then set `SECURE_FIELDS_AUDIT_DRIVER=database`.

Rows are buffered in memory and written in batched INSERTs of 50 rows, not one INSERT per read. A request that reads fewer than 1,000 encrypted values writes nothing until it ends. The hot path has no synchronous database write.

The buffer is written:

1. when the application terminates, at the end of each request;
2. after each queue job run by a worker, whether it was processed, failed, or failed and was released for a retry (a `sync` job belongs to the request that dispatched it and does not trigger a write);
3. as soon as it holds 1,000 rows.

### Inside a transaction

A write that would fall inside an open database transaction on the audit table's connection waits. It happens once a write can run outside the transaction, at the latest when the application terminates. This way a rolled-back transaction cannot take the audit rows with it.

### When a write fails

The failure and the number of rows lost are reported as an `error` on the configured audit channel. It is never swallowed. A process killed mid-request still loses its buffered rows, so treat the trail as an access record, not a transactional one.

## Log driver

The `log` driver writes to a Laravel log channel with no extra database queries. It suits high-throughput apps.

```env
SECURE_FIELDS_AUDIT=true
SECURE_FIELDS_AUDIT_DRIVER=log
SECURE_FIELDS_AUDIT_CHANNEL=daily
```

It writes the same events as the database driver, with different context keys:

- It names the model class `model` instead of `model_type`.
- It has no `user_agent`.
- A `decrypt` entry carries `model_id`, `field`, `user_id`, `action` and `ip_address`.
- A `key_rotation` entry carries only `model`, `ip_address` and `records_processed` (top level, not under `metadata`).

## Long-running workers

Audit logging also works under Octane, FrankenPHP, Swoole, RoadRunner and queue workers. See [Worker mode](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/worker-mode.md).
