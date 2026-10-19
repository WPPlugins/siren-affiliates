<?php

namespace Siren\EventForwarding\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Exceptions\EventReferenceNotFoundException;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;

/**
 * Turns one kind of Siren event into JSON data and back.
 *
 * This is the wire format a connected site uses to hand an event to Siren
 * Cloud. The site encodes the event it raised, and Cloud decodes the data
 * into the same event and broadcasts it. Both sides run the same codec, so
 * the format cannot drift between them.
 *
 * An event that carries a model, such as the Transaction behind a refund,
 * travels as a reference: the record's id plus whatever the receiving side
 * needs to find it. Decoding looks the record up in the receiving side's own
 * datastores.
 *
 * Encoded data holds only JSON values: null, booleans, numbers, strings,
 * lists and objects. The envelope around it, with the format version and the
 * sender's event id, belongs to {@see \Siren\EventForwarding\Core\Services\EventWireFormat}.
 *
 * encode() and getDedupeKey() take only the event class the codec names, and
 * throw an InvalidArgumentException for any other.
 */
interface EventCodec
{
    /**
     * The slug the event is sent to, as in POST /event/{slug}.
     *
     * Lowercase letters and hyphens only, so an API key scope of
     * `event:{slug}` can grant it.
     */
    public static function getSlug(): string;

    /**
     * The event class this codec handles.
     *
     * @return class-string<Event>
     */
    public static function getEventClass(): string;

    /**
     * Turns the event into JSON data.
     *
     * @return array<string, mixed>
     * @throws DatastoreErrorException When a reference could not be read.
     */
    public function encode(Event $event): array;

    /**
     * Rebuilds the event from JSON data.
     *
     * @param array<string, mixed> $data The `data` object of the envelope.
     * @param int $version The wire format version the sender used.
     * @param int|null $propertyId The Property the event came from, when the
     *        receiving side knows it. A codec then keeps the event to that
     *        Property: it qualifies the platform record the event names (see
     *        {@see \Siren\EventForwarding\Core\Services\ForwardedBinding}) and refuses a
     *        referenced record that belongs to another Property. Null keeps the
     *        event organization-wide.
     * @return Event An instance of the class getEventClass() names.
     * @throws InvalidEventPayloadException When the data has the wrong shape.
     * @throws EventReferenceNotFoundException When a referenced record does not exist here.
     * @throws \Siren\EventForwarding\Core\Exceptions\EventUnattributedException When the event names the shopper's opportunity by a tracking token that names none here.
     * @throws \Siren\EventForwarding\Core\Exceptions\EventReferenceRefusedException When a referenced record belongs to another Property.
     * @throws DatastoreErrorException When a referenced record could not be read.
     */
    public function decode(array $data, int $version, ?int $propertyId = null): Event;

    /**
     * The key a second delivery of the same event is recognised by.
     *
     * Return a key built from the event itself where the domain records the
     * fact once, such as one sale per order. Return null where the same fact
     * can rightly happen twice, such as a coupon applied again, and the
     * sender's event id is used instead.
     *
     * @param Event $event A decoded event.
     */
    public function getDedupeKey(Event $event): ?string;
}
