<?php

namespace Siren\Collaborators\Core\Services;

use DateTime;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Collaborators\Core\Datastores\CollaboratorFields\Interfaces\CollaboratorFieldsDatastore;
use Siren\Collaborators\Core\Models\CollaboratorField;

/**
 * The custom fields a merchant keeps about a collaborator: any extra data
 * that has no column of its own, such as the id a collaborator had in the
 * system the merchant moved from.
 *
 * Each field is a key and a text value. A key is lower case letters, digits
 * and underscores, 1 to 64 characters, and starts with a letter. A value is
 * text of up to 1000 characters. Setting a key to an empty value removes it,
 * so a collaborator never holds an empty field.
 *
 * Every platform keeps them, and nothing here depends on the edition.
 */
class CollaboratorFields
{
    /** The longest key. */
    public const KEY_LENGTH = 64;

    /** The longest value, in characters. */
    public const VALUE_LENGTH = 1000;

    /** What a key looks like. */
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /** What {@see normalizeKey()} puts before a label that starts with a digit. */
    public const DIGIT_PREFIX = 'field_';

    /**
     * The common accented letters and their plain forms. Where the intl
     * Normalizer is loaded it drops the accents of any other letter too.
     */
    protected const ACCENTS = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae',
        'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i',
        'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ö' => 'o', 'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y',
        'ÿ' => 'y', 'ß' => 'ss', 'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A',
        'Å' => 'A', 'Æ' => 'AE', 'Ç' => 'C', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O',
        'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U',
        'Ü' => 'U', 'Ý' => 'Y',
    ];

    /** The most fields one collaborator's read returns. */
    public const MAX_FIELDS = 500;

    public function __construct(
        protected CollaboratorFieldsDatastore $fields,
        protected DateFormatterService $dates
    ) {
    }

    /**
     * The collaborator's fields, by key, in key order.
     *
     * @return array<string, string>
     * @throws DatastoreErrorException
     */
    public function get(int $collaboratorId): array
    {
        $values = [];

        foreach ($this->rowsOf($collaboratorId) as $key => $field) {
            $values[$key] = $field->getValue();
        }

        return $values;
    }

    /**
     * Sets each given field on the collaborator and leaves the others as
     * they are. A key with an empty value, null, or only spaces is removed.
     * Values are trimmed, and numbers are kept as their text.
     *
     * Every key and value is checked before anything is written, so a bad
     * one changes nothing.
     *
     * @param array<array-key, mixed> $values By key.
     * @throws InvalidArgumentException When a key breaks the key rules, or a value is not text or is too long.
     * @throws DatastoreErrorException When a field could not be read or saved.
     */
    public function setMany(int $collaboratorId, array $values): void
    {
        $wanted = [];

        foreach ($values as $key => $value) {
            $key = (string) $key;

            if (!self::isValidKey($key)) {
                throw new InvalidArgumentException(\esc_html(sprintf(
                    'The custom field key "%s" is not valid. Use lower case letters, digits and underscores, up to %d characters, starting with a letter.',
                    $key,
                    self::KEY_LENGTH
                )));
            }

            $wanted[$key] = self::normalizeValue($key, $value);
        }

        if ($wanted === []) {
            return;
        }

        $held = $this->rowsOf($collaboratorId);

        foreach ($wanted as $key => $value) {
            $field = $held[$key] ?? null;

            if ($value === '') {
                if ($field !== null) {
                    $this->fields->delete($field->getId());
                }

                continue;
            }

            if ($field === null) {
                $this->create($collaboratorId, $key, $value);
            } elseif ($field->getValue() !== $value) {
                $this->update($field, $value);
            }
        }
    }

    /**
     * Removes every field the collaborator holds.
     *
     * @throws DatastoreErrorException
     */
    public function removeAll(int $collaboratorId): void
    {
        foreach ($this->rowsOf($collaboratorId) as $field) {
            $this->fields->delete($field->getId());
        }
    }

    /**
     * The keys any collaborator holds, each once, in order.
     *
     * @param positive-int $limit
     * @return list<string>
     * @throws DatastoreErrorException
     */
    public function keysInUse(int $limit = 200): array
    {
        return array_values(array_filter($this->fields->keysInUse($limit), [self::class, 'isValidKey']));
    }

    /**
     * Turns a label, such as a spreadsheet column heading, into a key:
     * "Old affiliate ID" becomes `old_affiliate_id`, and "affiliateId"
     * becomes `affiliate_id`. Accents are dropped, and anything else that
     * is not a letter or digit becomes one underscore. A label that starts
     * with a digit gets `field_` in front.
     *
     * @return string|null The key, or null when the label holds no letter or digit.
     */
    public static function normalizeKey(string $label): ?string
    {
        // Split words written together, as in "affiliateId".
        $key = (string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', trim($label));

        $key = strtr($key, self::ACCENTS);

        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($key, \Normalizer::FORM_D);
            $key = is_string($decomposed) ? (string) preg_replace('/\p{Mn}+/u', '', $decomposed) : $key;
        }

        $key = mb_strtolower($key);
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', $key), '_');

        if ($key === '') {
            return null;
        }

        if (preg_match('/^[a-z]/', $key) !== 1) {
            $key = self::DIGIT_PREFIX . $key;
        }

        $key = rtrim(substr($key, 0, self::KEY_LENGTH), '_');

        return self::isValidKey($key) ? $key : null;
    }

    /**
     * Whether a key follows the key rules: lower case letters, digits and
     * underscores, 1 to 64 characters, starting with a letter.
     */
    public static function isValidKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /**
     * A value as it is stored: trimmed text, or an empty string for one that
     * removes the key.
     *
     * @throws InvalidArgumentException When the value is not text or a number, or is too long.
     */
    public static function normalizeValue(string $key, mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException(\esc_html(sprintf('The custom field "%s" must be text.', $key)));
        }

        $value = trim((string) $value);

        if (mb_strlen($value) > self::VALUE_LENGTH) {
            throw new InvalidArgumentException(\esc_html(sprintf(
                'The custom field "%s" is too long. Keep it to %d characters.',
                $key,
                self::VALUE_LENGTH
            )));
        }

        return $value;
    }

    /**
     * @return array<string, CollaboratorField> By key.
     * @throws DatastoreErrorException
     */
    protected function rowsOf(int $collaboratorId): array
    {
        /** @var CollaboratorField[] $rows */
        $rows = $this->fields->andWhere(
            [['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]],
            self::MAX_FIELDS,
            null,
            'fieldKey',
            'ASC'
        );

        $byKey = [];

        foreach ($rows as $row) {
            $byKey[$row->getKey()] = $row;
        }

        ksort($byKey, SORT_STRING);

        return $byKey;
    }

    /**
     * Adds a field. When another request added the same key first, its row
     * takes this value instead.
     *
     * @throws DatastoreErrorException
     */
    protected function create(int $collaboratorId, string $key, string $value): void
    {
        try {
            $this->fields->create([
                'collaboratorId' => $collaboratorId,
                'fieldKey' => $key,
                'fieldValue' => $value,
            ]);
        } catch (DuplicateEntryException $e) {
            $field = $this->rowsOf($collaboratorId)[$key] ?? null;

            if ($field === null) {
                throw $e;
            }

            $this->update($field, $value);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function update(CollaboratorField $field, string $value): void
    {
        $this->fields->update($field->getId(), [
            'fieldValue' => $value,
            'dateModified' => $this->dates->getDateStringOrNull(new DateTime()),
        ]);
    }
}
