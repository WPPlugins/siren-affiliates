<?php

namespace Siren\EventForwarding\Core\Codecs;

use DateTime;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\StoreCoupon;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * What the four store coupon codecs share: one store coupon on the wire, the
 * integration that sent it, and the time of the change.
 *
 * Wire format of a single change:
 * ```
 * {"integration": "wc", "platformId": "881", "code": "SAVE20", "bindingCode": "", "deleted": false, "changedAt": 1760000000}
 * ```
 * `changedAt` is the change's Unix time, so a late event never undoes a
 * newer one on Cloud. Cloud rebuilds the event for the sending site's
 * Property, never one the data names.
 */
abstract class StoreCouponWire implements EventCodec
{
    public const CODE_MAX_LENGTH = 255;
    public const INTEGRATION_PATTERN = '/^[a-z0-9_-]{1,32}\z/';

    /** No coupon change happened before 2020. */
    protected const EARLIEST_TIME = 1577836800;

    /**
     * @return array<string, mixed>
     */
    protected static function couponToWire(StoreCoupon $coupon): array
    {
        return [
            'platformId' => $coupon->platformId,
            'code' => $coupon->code,
            'bindingCode' => $coupon->bindingCode,
            'deleted' => $coupon->deleted,
        ];
    }

    protected static function couponFromWire(WirePayloadReader $reader): StoreCoupon
    {
        $platformId = $reader->has('platformId') ? (string) ($reader->nullableText('platformId', Fields::PLATFORM_ID_LENGTH, 0) ?? '') : '';
        $code = $reader->has('code') ? (string) ($reader->nullableText('code', self::CODE_MAX_LENGTH, 0) ?? '') : '';
        $bindingCode = $reader->has('bindingCode') ? (string) ($reader->nullableText('bindingCode', self::CODE_MAX_LENGTH, 0) ?? '') : '';
        $deleted = $reader->has('deleted') ? $reader->raw('deleted') : false;

        if (!is_bool($deleted)) {
            throw $reader->failure('deleted', 'must be true or false');
        }

        if ($platformId === '' && $code === '') {
            throw $reader->failure('platformId', 'or code must name the coupon');
        }

        return new StoreCoupon($platformId, $code, $bindingCode, $deleted);
    }

    protected static function readIntegration(WirePayloadReader $reader): string
    {
        $integration = $reader->text('integration', 32);

        if (preg_match(self::INTEGRATION_PATTERN, $integration) !== 1) {
            throw $reader->failure('integration', 'must name an integration in lower-case letters, digits, underscores and hyphens');
        }

        return $integration;
    }

    protected static function readChangedAt(WirePayloadReader $reader): DateTime
    {
        $time = $reader->wholeNumber('changedAt', self::EARLIEST_TIME);

        return (new DateTime())->setTimestamp($time);
    }

    /**
     * A store coupon change happens once, but the same fact can rightly be
     * sent twice, and the identity service ignores an older one, so the
     * sender's event id tells deliveries apart.
     */
    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }
}
