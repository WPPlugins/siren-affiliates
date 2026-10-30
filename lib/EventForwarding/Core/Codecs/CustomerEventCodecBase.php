<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Commerce\Models\CustomerFact;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;

/**
 * Wire format of a store's customer events, sent to `customer-identified`,
 * `customer-created`, `customer-updated` and `customer-deleted`.
 *
 *     {
 *       "integration": "wc",
 *       "platformId": "42",
 *       "emailHash": "9f86d0…",
 *       "emailKeyId": "a1b2c3d4e5f6",
 *       "name": "Jane Smith",
 *       "trackingToken": "…",
 *       "changedAt": "2026-10-21T14:00:00+00:00",
 *       "onSale": true
 *     }
 *
 * `onSale` is sent on an identification a sale made, such as a checkout.
 *
 * Every field but `integration` may be missing or null. The email never
 * travels: a connected site hashes it under the org's key first, so the
 * hash is a 64 character hex HMAC. A plain email in any field is refused.
 *
 * The shopper's opportunity travels as for a sale (see {@see WithTrackingFields}):
 * a connected site sends `trackingToken`, which the forwarder puts in place
 * of the site's stand-in, and another sender may send `opportunityId`.
 * Unlike a sale, a token that names no opportunity is no failure: the event
 * still reaches a customer Siren keeps, and only an event on an opportunity
 * creates one.
 *
 * The event arrives kept to the sender's Property.
 */
abstract class CustomerEventCodecBase implements EventCodec
{
    use WithTrackingFields;

    public const NAME_MAX_LENGTH = 191;
    public const PLATFORM_ID_MAX_LENGTH = 191;

    public function __construct(protected OpportunityDatastore $opportunities, protected TrackingTokenResolver $tokens)
    {
    }

    /**
     * @param bool $onSale Whether a sale named the shopper, for an identification.
     */
    abstract protected function eventOf(CustomerFact $fact, bool $onSale): \Siren\Vendor\PHPNomad\Events\Interfaces\Event;

    /**
     * Whether a sale named the shopper, for an identification.
     */
    protected function onSaleOf(\Siren\Vendor\PHPNomad\Events\Interfaces\Event $event): bool
    {
        return false;
    }

    abstract protected function factOf(\Siren\Vendor\PHPNomad\Events\Interfaces\Event $event): CustomerFact;

    public function encode(\Siren\Vendor\PHPNomad\Events\Interfaces\Event $event): array
    {
        $fact = $this->factOf($event);

        $data = array_filter([
            'integration' => $fact->getIntegration(),
            'platformId' => $fact->getPlatformId(),
            'emailHash' => $fact->getEmailHash(),
            'emailKeyId' => $fact->getEmailKeyId(),
            'name' => $fact->getName(),
            'changedAt' => $fact->getChangedAt()->format(DATE_ATOM),
        ], static fn($value): bool => $value !== null);

        if ($this->onSaleOf($event)) {
            $data['onSale'] = true;
        }

        if ($fact->getOpportunityId() !== null) {
            // The forwarder swaps this for the shopper's tracking token.
            $data['opportunityId'] = $fact->getOpportunityId();
        }

        return $data;
    }

    public function decode(array $data, int $version, ?int $propertyId = null): \Siren\Vendor\PHPNomad\Events\Interfaces\Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'platformId', 'emailHash', 'emailKeyId', 'name', 'trackingToken', 'opportunityId', 'changedAt', 'onSale']);

        $integration = $reader->text('integration', 50);
        $hash = $reader->nullableText('emailHash', 64, 64);

        if ($hash !== null && preg_match('/^[a-f0-9]{64}\z/', $hash) !== 1) {
            throw $reader->failure('emailHash', 'must be the keyed hash of the email, never the email');
        }

        $changedAt = $reader->nullableText('changedAt', 64);
        $when = $changedAt === null ? null : \DateTime::createFromFormat(DATE_ATOM, $changedAt);

        if ($changedAt !== null && $when === false) {
            throw $reader->failure('changedAt', 'must be a date and time in ATOM format');
        }

        try {
            $fact = new CustomerFact(
                $integration,
                $reader->nullableText('platformId', self::PLATFORM_ID_MAX_LENGTH),
                $hash,
                $reader->nullableText('emailKeyId', 32),
                $reader->nullableText('name', self::NAME_MAX_LENGTH),
                $this->opportunityOf($reader, $propertyId),
                $propertyId,
                $when === false ? null : $when
            );
        } catch (\InvalidArgumentException $e) {
            throw $reader->failure('integration', $e->getMessage());
        }

        return $this->eventOf($fact, ($data['onSale'] ?? false) === true);
    }

    public function getDedupeKey(\Siren\Vendor\PHPNomad\Events\Interfaces\Event $event): ?string
    {
        return null;
    }

    /**
     * The shopper's opportunity, or null when the event names none Siren
     * knows.
     */
    protected function opportunityOf(WirePayloadReader $reader, ?int $propertyId): ?int
    {
        $sent = $reader->toArray();

        if (!array_key_exists('trackingToken', $sent) && !array_key_exists('opportunityId', $sent)) {
            return null;
        }

        try {
            return $this->readOpportunityId($reader, $this->tokens, $propertyId);
        } catch (\Siren\EventForwarding\Core\Exceptions\EventUnattributedException $e) {
            return null;
        }
    }
}
