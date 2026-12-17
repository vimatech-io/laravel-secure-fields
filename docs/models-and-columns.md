# Models and columns

How to declare encrypted fields on a model, which column types to use, and what not to do to an encrypted attribute.

## Casts

`SecureField` encrypts a scalar or a `Stringable`. Any other value raises a `SecureFieldsException` naming the model and field.

`SecureJson` works like a normal JSON cast, and the value is encrypted at rest:

```php
$user->metadata = ['api_key' => 'sk_live_...', 'tokens' => 42];
$user->save();

echo $user->metadata['api_key']; // "sk_live_..."
```

The value must encode to a JSON object or array. A scalar (`'hello'`, `42`, `true`) is refused with a `SecureFieldsException`. Use a `SecureField` cast for a single value.

## Column types

Use `TEXT` columns for encrypted fields. A payload is about 1.8 times the size of the plaintext, plus a fixed overhead.

A MySQL `TEXT` column holds 65,535 bytes. That caps the plaintext at about 36 KB. Use `MEDIUMTEXT` or `LONGTEXT` for larger values.

Add `nullable()` only if the field is really optional. The cast handles `null` either way.

Each searchable field also has a `{field}_hash` column, `string(64)`. See [Searching](https://github.com/vimatech-io/laravel-secure-fields/blob/main/docs/searching.md).

## Do not add a set mutator

Eloquent runs a set mutator (`Attribute::make(set: ...)` or `setEmailAttribute()`) instead of the cast. The value would then be stored in clear.

The package refuses such an assignment with a `SecureFieldsException`. It cannot see a mutator on another attribute that writes the encrypted column directly, so never do that either. Transform the value before you assign it.

## Searchable fields need a cast

A field listed in `$secureSearchable` must be cast to `SecureField` or `SecureJson`. Assigning it, or calling `secureWhere()` on it, without the cast raises a `SecureFieldsException`.
