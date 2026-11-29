<?php

namespace Siren\Reporting\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Siren's hourly scan found a store connection broken, after a day with no
 * activity, with no break already recorded for it.
 *
 * It fires once for each break, never while the connection stays broken. An
 * unknown check between two broken ones neither ends nor starts a break. Two
 * scans that find the same break at once raise it once. A connection that
 * checks ok and breaks again fires again.
 *
 * @see \Siren\Reporting\Service\Services\ConnectionHealthService Raises it.
 */
final class ConnectionMarkedBroken implements Event
{
    /**
     * @param int $connectionHealthId The connection health record.
     * @param string $kind What kind of connection it is, as the record holds it.
     * @param string $source The platform it connects, such as Shopify.
     * @param string $name The connection's name as the merchant knows it.
     * @param int|null $propertyId The property it belongs to.
     * @param string $propertyName That property's name.
     * @param string|null $reason What the check found, in plain words.
     * @param string $checkedAt When the check ran, as `Y-m-d H:i:s` in UTC.
     */
    public function __construct(
        public readonly int $connectionHealthId,
        public readonly string $kind,
        public readonly string $source,
        public readonly string $name,
        public readonly ?int $propertyId,
        public readonly string $propertyName,
        public readonly ?string $reason,
        public readonly string $checkedAt
    ) {
    }

    public static function getId(): string
    {
        return 'connection_marked_broken';
    }
}
