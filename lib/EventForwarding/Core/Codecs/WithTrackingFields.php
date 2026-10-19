<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\EventForwarding\Core\Exceptions\EventUnattributedException;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * How sales, leads and coupon uses name the shopper's opportunity.
 *
 * The data carries exactly one of:
 *
 * - `trackingToken`: text up to {@see TRACKING_TOKEN_MAX_LENGTH} characters,
 *   or null. The tracking value Siren Cloud gave the shopper's referral visit,
 *   forwarded untouched by a connected site. The receiving side resolves it
 *   with {@see TrackingTokenResolver}. Null, or a token that resolves to
 *   nothing, records nothing and answers `unattributed`, unless a connected
 *   site's sale is attributed by its customer or coupon (see
 *   {@see SaleTriggeredCodec}).
 * - `opportunityId`: a whole number from 1, the receiving side's own
 *   opportunity id, for a sender that already knows it.
 *
 * A connected site always sends `trackingToken`. When the event arrives
 * with a Property, which is how a connected site's events arrive,
 * `opportunityId` is refused: the site cannot know Cloud's opportunities, and
 * an id it sent would skip the token check. Each field counts as sent when its
 * key is present, even with a null value.
 */
trait WithTrackingFields
{
    /** The longest tracking token taken in. */
    public const TRACKING_TOKEN_MAX_LENGTH = 160;

    /**
     * @param int|null $propertyId The Property the event came from, or null for an organization-wide sender.
     * @throws InvalidEventPayloadException When both or neither field is present, when a Property sends opportunityId,
     *         or when a value has the wrong shape.
     * @throws EventUnattributedException When the token is null or names no opportunity.
     */
    protected function readOpportunityId(WirePayloadReader $reader, TrackingTokenResolver $tokens, ?int $propertyId = null): int
    {
        // A key sent with a null value is still sent.
        $hasToken = array_key_exists('trackingToken', $reader->toArray());
        $hasId = array_key_exists('opportunityId', $reader->toArray());

        if ($hasToken && $hasId) {
            throw $reader->failure('trackingToken', 'cannot be sent with opportunityId');
        }

        if ($hasId && $propertyId !== null) {
            throw $reader->failure('opportunityId', 'is not taken from a connected site. Send trackingToken instead');
        }

        if (!$hasToken) {
            return $reader->wholeNumber('opportunityId', 1);
        }

        $token = $reader->nullableText('trackingToken', self::TRACKING_TOKEN_MAX_LENGTH);
        $opportunityId = $token === null ? null : $tokens->resolveOpportunityId($token, $propertyId);

        if ($opportunityId === null) {
            throw new EventUnattributedException(
                \esc_html($reader->pathOf('trackingToken')),
                $token === null
                    ? 'The event carries no tracking token, so it could not be attributed. Nothing was recorded.'
                    : 'The tracking token does not match a known opportunity, so the event could not be attributed. Nothing was recorded.'
            );
        }

        return $opportunityId;
    }
}
