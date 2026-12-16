<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use VimaTech\SecureFields\Contracts\AuditLogger;
use VimaTech\SecureFields\Contracts\Encryptor;
use VimaTech\SecureFields\Exceptions\DecryptionException;
use VimaTech\SecureFields\Exceptions\SecureFieldsException;

/**
 * @implements CastsAttributes<array<string, mixed>, array<string, mixed>>
 */
class SecureJson implements CastsAttributes
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            $decrypted = app(Encryptor::class)->decrypt($value);
        } catch (DecryptionException $e) {
            throw DecryptionException::forField($model::class, $key, $e);
        }

        app(AuditLogger::class)->logDecryption($model, $key);

        $decoded = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            throw SecureFieldsException::jsonFieldHoldsScalar($model::class, $key);
        }

        /** @var array<string, mixed> */
        return $decoded;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return app(Encryptor::class)->encrypt(self::plaintext($value, $model, $key));
    }

    /**
     * @internal The string this cast encrypts, which the blind index also hashes.
     */
    public static function plaintext(mixed $value, Model $model, string $key): string
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);

        if (! is_array(json_decode($json, true))) {
            throw SecureFieldsException::jsonFieldGivenScalar($model::class, $key, get_debug_type($value));
        }

        return $json;
    }
}
