<?php

namespace Siren\EventForwarding\Core\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Exceptions\EventReferenceNotFoundException;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Interfaces\CarriesOptionalFields;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\EventCodecStorageService;

/**
 * The envelope a Siren event travels in between a connected site and Cloud.
 *
 * A site that forwards an event sends it to POST /event/{slug} with this body:
 *
 *     {
 *       "version": 1,
 *       "eventId": "5f0c2b1e-9d8a-4c3f-8e7d-6c5b4a392817",
 *       "origin": "site",
 *       "occurredAt": "2026-10-16T14:03:22+00:00",
 *       "data": { ...the event, as its codec encodes it... }
 *     }
 *
 * - `version` is the wire format version. Cloud refuses a version newer than
 *   it knows, so a sender can tell it must wait for Cloud to catch up.
 * - `eventId` is a UUID the sender chooses when it first queues the event and
 *   keeps for every retry. Cloud uses it to recognise a second delivery of an
 *   event that has no natural key of its own.
 * - `origin` says where the event was first raised: `site` for an event the
 *   site's own integrations raised, `cloud` for one the site raised again
 *   because a Cloud webhook told it to. Cloud refuses `cloud`, so an event
 *   can never travel round in a loop.
 * - `occurredAt` is when the event happened, in ISO 8601 with an offset, or
 *   null. Cloud dates the records the event writes by it, within the bounds
 *   in {@see \Siren\Core\Services\OccurredAtContext}.
 * - `data` is the event, encoded by the codec registered for the slug.
 * - `optional` is an object of fields a receiver may go without, left out when
 *   there are none. A receiver ignores whatever it does not read there, so a
 *   site and Cloud can update in either order. See {@see CarriesOptionalFields}.
 *
 * @see EventCodec
 */
class EventWireFormat
{
    /** The wire format version this code writes and the newest it reads. */
    public const VERSION = 1;

    /** An event the site's own integrations raised. */
    public const ORIGIN_SITE = 'site';

    /** An event the site raised again because a Cloud webhook told it to. */
    public const ORIGIN_CLOUD = 'cloud';

    /** @var string[] */
    public const ORIGINS = [self::ORIGIN_SITE, self::ORIGIN_CLOUD];

    /** The pattern an event id must match: a UUID of any version. */
    public const EVENT_ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(protected EventCodecStorageService $codecs)
    {
    }

    /**
     * Whether the event has a wire format, and so can be forwarded.
     */
    public function supports(Event $event): bool
    {
        return $this->codecs->getForEventClass(get_class($event)) !== null;
    }

    /**
     * The codec for an event, or null when it has no wire format.
     */
    public function getCodecForEvent(Event $event): ?EventCodec
    {
        return $this->codecs->getForEventClass(get_class($event));
    }

    /**
     * The codec registered under a slug, or null when there is none.
     */
    public function getCodec(string $slug): ?EventCodec
    {
        return $this->codecs->get($slug);
    }

    /**
     * Turns an event into the slug to send it to and the body to send.
     *
     * @param string $eventId A UUID the sender chose for this event. Keep it for every retry.
     * @param DateTimeInterface|null $occurredAt When the event happened.
     * @param string $origin {@see ORIGIN_SITE}, or {@see ORIGIN_CLOUD} for an event raised again from a Cloud webhook.
     * @return array{slug: string, body: array{version: int, eventId: string, origin: string, occurredAt: string|null, data: array<string, mixed>, optional?: array<string, mixed>}}
     * @throws InvalidEventPayloadException When the event has no wire format or an envelope field is unusable.
     * @throws DatastoreErrorException When a reference could not be read.
     */
    public function toPayload(Event $event, string $eventId, ?DateTimeInterface $occurredAt = null, string $origin = self::ORIGIN_SITE): array
    {
        $codec = $this->getCodecForEvent($event);

        if ($codec === null) {
            throw new InvalidEventPayloadException('event', get_class($event) . ' has no wire format.');
        }

        if (preg_match(self::EVENT_ID_PATTERN, $eventId) !== 1) {
            throw new InvalidEventPayloadException('eventId', 'eventId must be a UUID.');
        }

        if (!in_array($origin, self::ORIGINS, true)) {
            throw new InvalidEventPayloadException('origin', 'origin must be one of: ' . implode(', ', self::ORIGINS) . '.');
        }

        $body = [
            'version' => self::VERSION,
            'eventId' => strtolower($eventId),
            'origin' => $origin,
            'occurredAt' => $occurredAt === null
                ? null
                : DateTimeImmutable::createFromInterface($occurredAt)->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
            'data' => $codec->encode($event),
        ];
        $optional = $codec instanceof CarriesOptionalFields ? $codec->encodeOptional($event) : [];

        if ($optional !== []) {
            $body['optional'] = $optional;
        }

        return ['slug' => $codec::getSlug(), 'body' => $body];
    }

    /**
     * Rebuilds an event from the slug it was sent to and the body.
     *
     * @param array<string, mixed> $body
     * @throws InvalidEventPayloadException When the slug is unknown or the body has the wrong shape.
     * @throws EventReferenceNotFoundException When a referenced record does not exist here.
     * @throws DatastoreErrorException When a referenced record could not be read.
     */
    public function fromPayload(string $slug, array $body): Event
    {
        $codec = $this->getCodec($slug);

        if ($codec === null) {
            throw new InvalidEventPayloadException('slug', "No event is sent to the slug '$slug'.");
        }

        $envelope = $this->readEnvelope($body);

        return $this->withOptional($codec, $codec->decode($envelope['data'], $envelope['version']), $envelope['optional']);
    }

    /**
     * The decoded event with the optional fields its codec can use.
     *
     * @param array<string, mixed> $optional The envelope's `optional` object.
     */
    public function withOptional(EventCodec $codec, Event $event, array $optional): Event
    {
        return $codec instanceof CarriesOptionalFields ? $codec->applyOptional($event, $optional) : $event;
    }

    /**
     * Reads and checks the envelope.
     *
     * @param array<string, mixed> $body
     * @return array{version: int, eventId: string, origin: string, occurredAt: DateTimeImmutable|null, data: array<string, mixed>, optional: array<string, mixed>}
     * @throws InvalidEventPayloadException
     */
    public function readEnvelope(array $body): array
    {
        $reader = new WirePayloadReader($body, 'body');
        $version = $reader->wholeNumber('version', 1, self::VERSION);
        $eventId = $reader->text('eventId', 36);

        if (preg_match(self::EVENT_ID_PATTERN, $eventId) !== 1) {
            throw $reader->failure('eventId', 'must be a UUID');
        }

        $origin = $reader->text('origin', 16);

        if (!in_array($origin, self::ORIGINS, true)) {
            throw $reader->failure('origin', 'must be one of: ' . implode(', ', self::ORIGINS));
        }

        return [
            'version' => $version,
            'eventId' => strtolower($eventId),
            'origin' => $origin,
            'occurredAt' => $this->readOccurredAt($reader),
            'data' => WirePayloadReader::fromValue($reader->raw('data'), 'data')->toArray(),
            // Whatever a sender puts here, it never costs the event.
            'optional' => is_array($body['optional'] ?? null) ? $body['optional'] : [],
        ];
    }

    /**
     * @throws InvalidEventPayloadException
     */
    protected function readOccurredAt(WirePayloadReader $reader): ?DateTimeImmutable
    {
        $value = $reader->nullableText('occurredAt', 64);

        if ($value === null) {
            return null;
        }

        $pattern = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

        try {
            if (preg_match($pattern, $value) !== 1) {
                throw new \Exception('Not ISO 8601 with an offset.');
            }

            return new DateTimeImmutable($value);
        } catch (\Exception $e) {
            throw $reader->failure('occurredAt', 'must be an ISO 8601 date and time with an offset, such as 2026-10-16T14:03:22+00:00');
        }
    }
}
