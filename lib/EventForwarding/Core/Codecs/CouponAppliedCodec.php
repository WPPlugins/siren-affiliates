<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CouponApplied;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Exceptions\EventReferenceNotFoundException;
use Siren\EventForwarding\Core\Exceptions\EventUnattributedException;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Wire format of {@see CouponApplied}, sent to `coupon-applied`.
 *
 *     { "code": "SAVE10-JANE", "opportunityId": 381, "source": "wc" }
 *
 * `source` is optional: the integration the coupon belongs to, such as `wc`
 * or `edd` ({@see CouponAliasType}). Cloud looks the code up among that
 * integration's codes on the sender's Property first. A sender that leaves it
 * out has its code looked up among every WordPress platform's codes there.
 *
 * The opportunity travels by id, and Cloud reads it from its own
 * opportunities. A connected site sends `trackingToken` in place of
 * `opportunityId`, see {@see WithTrackingFields}. A shopper can rightly apply a code more than once, so a
 * repeat is recognised by the sender's event id only.
 */
class CouponAppliedCodec implements EventCodec
{
    /** The longest coupon code accepted. */
    public const CODE_MAX_LENGTH = 255;

    use WithTrackingFields;

    public function __construct(protected OpportunityDatastore $opportunities, protected TrackingTokenResolver $tokens)
    {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::COUPON_APPLIED;
    }

    public static function getEventClass(): string
    {
        return CouponApplied::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        $data = [
            'code' => $event->getCode(),
            'opportunityId' => $event->getOpportunity()->getId(),
        ];

        if ($event->getSource() !== null) {
            $data['source'] = $event->getSource();
        }

        return $data;
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['code', 'opportunityId', 'trackingToken', 'source']);
        $code = $reader->text('code', self::CODE_MAX_LENGTH);
        $source = $reader->nullableText('source', 32);

        if ($source !== null && preg_match(CouponAliasType::SOURCE_PATTERN, $source) !== 1) {
            throw $reader->failure('source', 'must name an integration in lower-case letters, digits, underscores and hyphens');
        }

        $opportunityId = $this->readOpportunityId($reader, $this->tokens, $propertyId);

        try {
            $opportunity = $this->opportunities->find($opportunityId);
        } catch (RecordNotFoundException $e) {
            $opportunity = null;
        }

        if (!$opportunity instanceof Opportunity && array_key_exists('trackingToken', $data)) {
            // A token that names no opportunity here attributes nothing, as
            // it does for a sale. The site has nothing better to send later.
            throw new EventUnattributedException(
                \esc_html($reader->pathOf('trackingToken')),
                'The tracking token does not match a known opportunity, so the coupon use could not be attributed. Nothing was recorded.'
            );
        }

        if (!$opportunity instanceof Opportunity) {
            throw new EventReferenceNotFoundException(
                \esc_html($reader->pathOf('opportunityId')),
                "No opportunity with the id $opportunityId exists."
            );
        }

        return new CouponApplied($code, $opportunity, $source);
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): CouponApplied
    {
        if (!$event instanceof CouponApplied) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CouponApplied::class . ' only.'));
        }

        return $event;
    }
}
