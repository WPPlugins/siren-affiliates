<?php

namespace Siren\Properties\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Store credit in a custom currency became spendable on a Property.
 *
 * @see \Siren\Properties\Service\Services\StoredCurrencyStoreBindings
 */
final class CurrencyBoundToProperty implements Event
{
    public function __construct(
        public readonly string $currencyCode,
        public readonly int $propertyId,
    ) {
    }

    public static function getId(): string
    {
        return 'currency_bound_to_property';
    }
}
