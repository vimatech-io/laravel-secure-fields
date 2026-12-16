<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use VimaTech\SecureFields\Casts\SecureField;
use VimaTech\SecureFields\Casts\SecureJson;
use VimaTech\SecureFields\Contracts\Encryptor;
use VimaTech\SecureFields\Exceptions\SecureFieldsException;
use VimaTech\SecureFields\Support\SecureFieldResolver;

/**
 * @mixin Model
 */
trait HasSecureFields
{
    use HasSearchableFields {
        scopeSecureWhere as private whereBlindIndexMatches;
    }

    public function initializeHasSecureFields(): void
    {
        $this->hidden = array_merge($this->hidden, $this->getSecureFields());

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
        if (! in_array($key, $this->getSecureSearchableFields(), true)) {
            return parent::setAttribute($key, $value);
        }

        $this->ensureEncrypted($key);

        $result = parent::setAttribute($key, $value);

        /** @var class-string<SecureField|SecureJson> $cast */
        $cast = $this->getCasts()[$key];

        $this->writeSearchIndex($key, $value === null ? null : $cast::plaintext($value));

        return $result;
    }

    /**
     * setAttribute() owns the index on this model: a second writer on saving
     * could overwrite it from a stale $secureFieldValues.
     */
    protected function updateSearchIndexes(): void {}

    public function scopeSecureWhere(Builder $query, string $field, string $value): Builder
    {
        if (in_array($field, $this->getSecureSearchableFields(), true)) {
            $this->ensureEncrypted($field);
        }

        return $this->whereBlindIndexMatches($query, $field, $value);
    }

    private function ensureEncrypted(string $searchableField): void
    {
        if (! in_array($searchableField, $this->getSecureFields(), true)) {
            throw SecureFieldsException::searchableFieldNotEncrypted(static::class, $searchableField);
        }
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
        return (int) config('secure-fields.masking.visible_end', 4);
    }

    private function configuredMaskCharacter(): string
    {
        return (string) config('secure-fields.masking.character', '*');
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
