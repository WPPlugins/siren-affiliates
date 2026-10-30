<?php

namespace Siren\Configs\Service\Validations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Interfaces\CurrencyStoreBindings;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsWholeNumber;

/**
 * The stores a custom currency is bound to, as a request sends them: a list
 * of at least one store id, each a store of the current org.
 */
final class IsStoreList
{
    /** The most stores one currency can name. */
    public const MAX_STORES = 200;

    public static function for(CurrencyStoreBindings $bindings): IsListOf
    {
        return (new IsListOf(
            fn($member) => (IsWholeNumber::parse($member) ?? 0) > 0
                ? []
                : [['field' => '', 'message' => 'must be a positive whole number']],
            self::MAX_STORES,
            1
        ))->withListCheck(function (array $ids) use ($bindings): ?string {
            try {
                $foreign = $bindings->foreignStores(array_map('intval', $ids));
            } catch (DatastoreErrorException $e) {
                return 'could not be checked, so try again in a moment';
            }

            return $foreign === [] ? null : 'may only name stores of your organization';
        });
    }

    /**
     * The ids a request named, as whole numbers without repeats.
     *
     * @param mixed $value
     * @return int[]
     */
    public static function idsFrom(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $value)));
    }
}
