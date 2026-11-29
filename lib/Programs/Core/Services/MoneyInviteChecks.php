<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;

/**
 * What the three money-invite preview routes check in a draft. A draft names
 * records by id, so each list is read inside the org later, where an id from
 * another org counts for nothing.
 */
final class MoneyInviteChecks
{
    /** The most collaborator ids a draft may name. The preview reads the first thousand. */
    public const MAX_COLLABORATORS = 5000;

    /**
     * @param array<string> $currencies The currency codes the org knows.
     * @return array<string, ValidationSet>
     */
    public static function draft(array $currencies): array
    {
        return [
            'units' => (new ValidationSet())->addValidation(fn() => (new IsOneOf(array_merge([''], $currencies)))->nullable()),
            'status' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf(['active', 'inactive', 'draft', 'deleted'])),
            'collaboratorGroupId' => (new ValidationSet())->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
            'collaboratorIds' => self::collaboratorIds(),
        ];
    }

    public static function collaboratorIds(): ValidationSet
    {
        return (new ValidationSet())->addValidation(fn() => IsListOf::ofIds(self::MAX_COLLABORATORS)->nullable());
    }

    /**
     * @return list<int>
     */
    public static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter(array_map('intval', $value), static fn(int $id): bool => $id > 0)) : [];
    }
}
