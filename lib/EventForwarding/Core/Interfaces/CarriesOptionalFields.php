<?php

namespace Siren\EventForwarding\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A codec with fields a receiver may safely go without.
 *
 * A receiver refuses a key an event's `data` does not name, and refuses a
 * newer envelope version, so a field added to `data` would cost a connected
 * site every such event until Siren Cloud caught up. A site and Cloud update
 * in either order, so a field added after a format shipped travels beside the
 * data, in the envelope's `optional` object. A receiver reads the ones it
 * knows and ignores everything else there, and one that predates the object
 * ignores all of it.
 *
 * @see \Siren\EventForwarding\Core\Services\EventWireFormat
 */
interface CarriesOptionalFields
{
    /**
     * The fields to send beside the data. Empty when there are none.
     *
     * @return array<string, mixed>
     */
    public function encodeOptional(Event $event): array;

    /**
     * The decoded event with the optional fields it can use. A field that is
     * missing or that this side cannot read leaves the event as it is. This
     * never refuses an event.
     *
     * @param array<string, mixed> $optional
     */
    public function applyOptional(Event $event, array $optional): Event;
}
