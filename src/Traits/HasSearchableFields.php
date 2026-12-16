<?php

declare(strict_types=1);

namespace VimaTech\SecureFields\Traits;

use Illuminate\Database\Eloquent\Builder;
use VimaTech\SecureFields\Contracts\HashEngine;
use VimaTech\SecureFields\Exceptions\SecureFieldsException;
use VimaTech\SecureFields\Support\SecureFieldResolver;

/**
 * Adds searchable encrypted field support to Eloquent models.
 *
 * Define searchable fields in your model:
 *
 * protected array $secureSearchable = ['email', 'phone'];
 *
 * HasSecureFields indexes a searchable field when it is assigned. Used on its
 * own, this trait indexes from $secureFieldValues, which you populate before
 * saving, and only when the saving event fires.
 */
trait HasSearchableFields
{
    /**
     * Plaintext to index on the next save, filled by the application when this
     * trait is used without HasSecureFields. HasSecureFields never fills it.
     *
     * @var array<string, string>
     */
    protected array $secureFieldValues = [];

    public static function bootHasSearchableFields(): void
    {
        static::saving(function (self $model) {
            $model->updateSearchIndexes();
        });

        static::saved(function (self $model) {
            $model->secureFieldValues = [];
        });
    }

    /**
     * Query by encrypted field using the hash index.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeSecureWhere(Builder $query, string $field, string $value): Builder
    {
        if ($this->indexedOnAssignment() && in_array($field, $this->getSecureSearchableFields(), true)) {
            $this->ensureSearchableFieldIsEncrypted($field);
        }

        $hashEngine = app(HashEngine::class);
        $column = $this->getSearchIndexColumn($field);

        return $query->where($column, $hashEngine->hash($value));
    }

    /**
     * Update hash indexes for searchable fields before save.
     */
    protected function updateSearchIndexes(): void
    {
        if ($this->indexedOnAssignment()) {
            return;
        }

        $searchableFields = $this->getSecureSearchableFields();

        if (empty($searchableFields)) {
            return;
        }

        $dirtySearchable = array_filter(
            $searchableFields,
            fn (string $field) => $this->isDirty($field) || ! $this->exists
        );

        if (empty($dirtySearchable)) {
            return;
        }

        foreach ($dirtySearchable as $field) {
            if (array_key_exists($field, $this->attributes) && $this->attributes[$field] === null) {
                $this->writeSearchIndex($field, null);

                continue;
            }

            $plaintext = $this->getOriginalPlaintext($field);

            if ($plaintext !== null) {
                $this->writeSearchIndex($field, $plaintext);
            }
        }
    }

    protected function writeSearchIndex(string $field, ?string $plaintext): void
    {
        $this->attributes[$this->getSearchIndexColumn($field)] = $this->searchIndexFor($plaintext);
    }

    protected function searchIndexFor(?string $plaintext): ?string
    {
        return $plaintext === null ? null : app(HashEngine::class)->hash($plaintext);
    }

    /**
     * HasSecureFields writes the index in setAttribute(). A second writer on
     * saving could overwrite it from a stale $secureFieldValues.
     */
    private function indexedOnAssignment(): bool
    {
        return in_array(HasSecureFields::class, class_uses_recursive($this), true);
    }

    private function ensureSearchableFieldIsEncrypted(string $field): void
    {
        if (! in_array($field, SecureFieldResolver::resolve($this), true)) {
            throw SecureFieldsException::searchableFieldNotEncrypted(static::class, $field);
        }
    }

    /**
     * Get the original plaintext value before encryption cast.
     */
    protected function getOriginalPlaintext(string $field): ?string
    {
        $value = $this->attributes[$field] ?? null;

        if ($value === null) {
            return null;
        }

        return $this->getOriginalSecureValue($field);
    }

    /**
     * Get the value the user originally assigned before encryption.
     */
    protected function getOriginalSecureValue(string $field): ?string
    {
        return $this->secureFieldValues[$field] ?? null;
    }

    /**
     * Get the list of searchable encrypted fields.
     *
     * @return array<string>
     */
    protected function getSecureSearchableFields(): array
    {
        return $this->secureSearchable ?? [];
    }

    /**
     * Get the hash index column name for a field.
     */
    public function getSearchIndexColumn(string $field): string
    {
        return $field.'_hash';
    }
}
