<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Exceptions;

use RuntimeException;

class SecureFieldsException extends RuntimeException
{
    public static function missingEncryptionKey(): self
    {
        return new self(
            'No encryption key is configured. Set SECURE_FIELDS_KEY to a base64-encoded 32-byte key, '
            .'for example with: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;". '
            .'If this application already stored values encrypted with a key derived from APP_KEY, '
            .'set secure-fields.derive_keys_from_app_key to true instead: any other key leaves those values unreadable.'
        );
    }

    public static function missingHashKey(): self
    {
        return new self(
            'No hash key is configured. Set SECURE_FIELDS_HASH_KEY to at least 32 characters, '
            .'for example with: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;". '
            .'If this application already built blind indexes with a key derived from APP_KEY, '
            .'set secure-fields.derive_keys_from_app_key to true instead: any other key stops secureWhere() from matching.'
        );
    }

    public static function searchableFieldNotEncrypted(string $model, string $field): self
    {
        return new self(
            "[{$model}::{$field}] is listed in \$secureSearchable but is not cast to SecureField or SecureJson, "
            .'so it would be stored in clear and never indexed. Add the cast, or remove the field from $secureSearchable.'
        );
    }

    public static function jsonFieldGivenScalar(string $model, string $field, string $type): self
    {
        return new self(
            "[{$model}::{$field}] is cast to SecureJson, which only stores a value that encodes to a JSON object or array, "
            ."[{$type}] given. Wrap the value in an array, or cast the field to SecureField."
        );
    }

    public static function jsonFieldHoldsScalar(string $model, string $field): self
    {
        return new self(
            "[{$model}::{$field}] holds a JSON scalar, which SecureJson cannot return as an array. "
            ."An earlier release accepted it on write: recover it with SecureFields::decrypt(\$model->getRawOriginal('{$field}')) "
            .'and store it again as an array.'
        );
    }

    public static function secureFieldHasSetMutator(string $model, string $field): self
    {
        return new self(
            "[{$model}::{$field}] is cast to SecureField or SecureJson and also has a set mutator. "
            .'Eloquent applies the mutator instead of the cast, so the value would be stored in clear. '
            .'Transform the value before assigning it, or remove the mutator.'
        );
    }

    public static function stringFieldGivenNonString(string $model, string $field, string $type): self
    {
        return new self(
            "[{$model}::{$field}] is cast to SecureField, which stores a scalar or a Stringable, [{$type}] given. "
            .'Convert the value to a string, or cast the field to SecureJson.'
        );
    }
}
