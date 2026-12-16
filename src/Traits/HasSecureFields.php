<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Traits;

use Illuminate\Database\Eloquent\Model;
use VimaTech\SecureFields\Casts\SecureField;
use VimaTech\SecureFields\Casts\SecureJson;
use VimaTech\SecureFields\Contracts\Encryptor;
use VimaTech\SecureFields\Exceptions\DecryptionException;
use VimaTech\SecureFields\Exceptions\SecureFieldsException;
use VimaTech\SecureFields\Support\SecureFieldResolver;

/**
 * @mixin Model
 */
trait HasSecureFields
{
    use HasSearchableFields;

    public function initializeHasSecureFields(): void
    {
        $this->hidden = array_values(array_merge($this->hidden, $this->getSecureFields()));

        foreach ($this->getSecureSearchableFields() as $field) {
            $this->hidden[] = $this->getSearchIndexColumn($field);
        }
    }

    /**
     * The blind index is written here rather than on the saving event, so that
     * saveQuietly() and withoutEvents() keep it current and no plaintext copy
     * outlives the assignment.
     */
    public function setAttribute($key, $value)
    {
        if (in_array($key, $this->getSecureFields(), true)
            && ($this->hasSetMutator($key) || $this->hasAttributeSetMutator($key))) {
            throw SecureFieldsException::secureFieldHasSetMutator(static::class, $key);
        }

        if (! in_array($key, $this->getSecureSearchableFields(), true)) {
            return parent::setAttribute($key, $value);
        }

        $this->ensureSearchableFieldIsEncrypted($key);

        /** @var class-string<SecureField|SecureJson> $cast */
        $cast = $this->getCasts()[$key];

        // Hashed before assigning, so a failure leaves neither the value nor the index changed.
        $index = $this->searchIndexFor($value === null ? null : $cast::plaintext($value, $this, $key));

        $result = parent::setAttribute($key, $value);

        $this->attributes[$this->getSearchIndexColumn($key)] = $index;

        return $result;
    }

    public function masked(string $field, ?int $visibleEnd = null, ?string $maskChar = null): ?string
    {
        $value = $this->getAttribute($field);

        if ($value === null || ! is_string($value)) {
            return null;
        }

        return $this->maskSecureValue(
            $value,
            $visibleEnd ?? $this->configuredVisibleEnd(),
            $maskChar ?? $this->configuredMaskCharacter()
        );
    }

    private function configuredVisibleEnd(): int
    {
        return config()->integer('secure-fields.masking.visible_end', 4);
    }

    private function configuredMaskCharacter(): string
    {
        return config()->string('secure-fields.masking.character', '*');
    }

    private function maskSecureValue(string $value, int $visibleEnd, string $maskChar): string
    {
        if ($visibleEnd < 0) {
            throw new SecureFieldsException("Masking visible_end must be zero or greater, [{$visibleEnd}] given.");
        }

        $length = mb_strlen($value);

        if ($visibleEnd === 0 || $length <= $visibleEnd) {
            return str_repeat($maskChar, $length);
        }

        return str_repeat($maskChar, $length - $visibleEnd).mb_substr($value, -$visibleEnd);
    }

    /**
     * @return array<string>
     */
    protected function getSecureFields(): array
    {
        return SecureFieldResolver::resolve($this);
    }

    /**
     * Bypasses the audit log. Never expose through a public API or a data export.
     */
    protected function getSecureRawValue(string $field): ?string
    {
        $raw = $this->getAttributeFromArray($field);

        if ($raw === null) {
            return null;
        }

        if (! is_string($raw)) {
            throw DecryptionException::invalidPayload();
        }

        return app(Encryptor::class)->decrypt($raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSecureArray(): array
    {
        return (clone $this)->makeHidden($this->getSecureFields())->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function toMaskedArray(): array
    {
        $secureFields = $this->getSecureFields();
        $array = (clone $this)->makeVisible($secureFields)->toArray();

        $visibleEnd = $this->configuredVisibleEnd();
        $maskChar = $this->configuredMaskCharacter();

        foreach ($secureFields as $field) {
            if (! isset($array[$field])) {
                continue;
            }

            if (! is_string($array[$field])) {
                unset($array[$field]);

                continue;
            }

            $array[$field] = $this->maskSecureValue($array[$field], $visibleEnd, $maskChar);
        }

        return $array;
    }
}
