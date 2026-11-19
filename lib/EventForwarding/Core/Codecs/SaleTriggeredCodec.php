<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\SaleTriggered;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\TransactionDetailsWireFormat;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\SiteCustomerTypes;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Wire format of {@see SaleTriggered}, sent to `sale-triggered`.
 *
 *     {
 *       "opportunityId": 381,
 *       "source": "wc",
 *       "bindingId": "1042",
 *       "bindingType": "wc_order",
 *       "transactionDetails": [ ...lines, see TransactionDetailsWireFormat... ],
 *       "couponCodes": ["JANE10"],
 *       "customer": {"type": "wordpress_user", "id": "42"}
 *     }
 *
 * `couponCodes` is optional: the coupon codes the order used. Cloud attributes
 * a sale that carries no usable tracking token by those of them that are an
 * active collaborator's coupon alias (see
 * {@see \Siren\Events\Core\Services\ForwardedCouponAttribution}). The codes
 * only help attribution, so a malformed list never costs the sale: an entry
 * that is not text of 1 to {@see CODE_MAX_LENGTH} characters is passed over,
 * only the first {@see COUPON_CODES_MAX} are read, and a value that is not a
 * list counts as no codes.
 *
 * `customer` is optional: the WordPress user on the sending site that placed
 * the order. Cloud keeps it to the site's Property
 * (`wordpress_user@property:5`), links it to the opportunity the sale's token
 * names, and when the token attributes nothing, finds the customer's
 * opportunity there, as a site that runs Siren itself finds a signed-in
 * customer's (see
 * {@see \Siren\EventForwarding\Core\Services\ForwardedCustomerOpportunity}). It too only
 * helps attribution, so a value of the wrong shape counts as no customer.
 * `type` is {@see CUSTOMER_TYPE}, or `{integration}_customer` for an
 * integration the sending site reported with customers, such as
 * `medusa_customer` from a Medusa store (see {@see readCustomer()}). `id` is
 * text or a whole number of 1 to {@see Mapping::EXTERNAL_ID_MAX_LENGTH}
 * characters, with no space at either end for an `{integration}_customer`.
 *
 * A connected site sends `trackingToken` in place of `opportunityId`, see
 * {@see WithTrackingFields}. bindingId and bindingType name
 * the order and are required: sale ingestion finds the transaction it
 * recorded by its order, and every integration names one. A repeat is
 * recognised by the order: one sale per bindingType and bindingId.
 */
class SaleTriggeredCodec implements EventCodec
{
    use WithBindingFields;
    use WithTrackingFields;

    /** The most coupon codes a sale may carry. */
    public const COUPON_CODES_MAX = 20;

    /** The longest coupon code accepted. */
    public const CODE_MAX_LENGTH = 255;

    /** The customer type every site may name: a WordPress user on the sending site. */
    public const CUSTOMER_TYPE = ForwardedBinding::SITE_USER_TYPE;

    public function __construct(protected TransactionDetailsWireFormat $details, protected TrackingTokenResolver $tokens)
    {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::SALE_TRIGGERED;
    }

    public static function getEventClass(): string
    {
        return SaleTriggered::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'opportunityId' => $event->getOpportunityId(),
            'source' => $event->getSource(),
            'bindingId' => $event->getBindingId(),
            'bindingType' => $event->getBindingDataType(),
            'transactionDetails' => $this->details->encode($event->getTransactionDetails()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        return $this->read($data, $propertyId, null);
    }

    /**
     * Rebuilds the sale on an opportunity the receiving side chose, such as
     * one it opened for the sale's coupon. The tracking fields are not read.
     *
     * @param array<string, mixed> $data
     * @throws InvalidEventPayloadException When the data has the wrong shape.
     */
    public function decodeForOpportunity(array $data, int $version, ?int $propertyId, int $opportunityId): SaleTriggered
    {
        return $this->read($data, $propertyId, $opportunityId);
    }

    /**
     * The usable coupon codes the sale carries, without repeats. Entries that
     * are not text of 1 to {@see CODE_MAX_LENGTH} characters are passed over.
     *
     * @param array<string, mixed> $data
     * @return string[]
     */
    public function readCouponCodes(array $data): array
    {
        $listed = $data['couponCodes'] ?? null;

        if (!is_array($listed) || !array_is_list($listed)) {
            return [];
        }

        $codes = [];

        foreach (array_slice($listed, 0, self::COUPON_CODES_MAX) as $code) {
            if (is_string($code) && $code !== '' && mb_strlen($code) <= self::CODE_MAX_LENGTH) {
                $codes[$code] = true;
            }
        }

        return array_keys($codes);
    }

    /**
     * The customer the sale names, or null when it names none or the value
     * has the wrong shape.
     *
     * The type is {@see CUSTOMER_TYPE}, or `{integration}_customer` for one of
     * the given integrations, such as `medusa_customer` when `medusa` is
     * given. The caller says which integrations the sending site may name
     * customers of ({@see \Siren\EventForwarding\Core\Services\SiteCustomerTypes::integrationsFor()}).
     * With none given, only {@see CUSTOMER_TYPE} is read. A
     * {@see CUSTOMER_TYPE} id is text or a whole number of 1 to
     * {@see Mapping::EXTERNAL_ID_MAX_LENGTH} characters. An
     * `{integration}_customer` id, once a whole number is read as text, must
     * pass {@see \Siren\EventForwarding\Core\Services\SiteCustomerTypes::isCustomerId()},
     * the rule the customer data routes use, so every link a sale writes is
     * one the site can export and erase.
     *
     * @param array<string, mixed> $data
     * @param list<string> $integrations The integrations whose `{integration}_customer` type the sale may name.
     * @return array{type: string, id: string}|null
     */
    public function readCustomer(array $data, array $integrations = []): ?array
    {
        $customer = $data['customer'] ?? null;

        if (!is_array($customer) || (array_keys($customer) !== ['type', 'id'] && array_keys($customer) !== ['id', 'type'])) {
            return null;
        }

        $type = $customer['type'];
        $id = is_int($customer['id']) && $customer['id'] > 0 ? (string) $customer['id'] : $customer['id'];

        if ($type === self::CUSTOMER_TYPE) {
            if (!is_string($id) || $id === '' || mb_strlen($id) > Mapping::EXTERNAL_ID_MAX_LENGTH) {
                return null;
            }

            return ['type' => self::CUSTOMER_TYPE, 'id' => $id];
        }

        if (
            !is_string($type)
            || !in_array($type, array_map(SiteCustomerTypes::forIntegration(...), $integrations), true)
            || !is_string($id)
            || !SiteCustomerTypes::isCustomerId($id)
        ) {
            return null;
        }

        return ['type' => $type, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $data
     * @throws InvalidEventPayloadException
     * @throws \Siren\EventForwarding\Core\Exceptions\EventUnattributedException
     */
    protected function read(array $data, ?int $propertyId, ?int $opportunityId): SaleTriggered
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['opportunityId', 'trackingToken', 'source', 'bindingId', 'bindingType', 'transactionDetails', 'couponCodes', 'customer']);
        $this->readCouponCodes($data);
        $bindingId = $reader->identifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH);
        $bindingType = ForwardedBinding::qualify($reader->text('bindingType', ForwardedBinding::TYPE_MAX_LENGTH), $propertyId);
        $details = $this->details->decode($reader, 'transactionDetails');
        $source = $reader->text('source', self::SOURCE_MAX_LENGTH);

        return new SaleTriggered(
            $opportunityId ?? $this->readOpportunityId($reader, $this->tokens, $propertyId),
            $details,
            $source,
            $bindingId,
            $bindingType
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        $event = $this->expect($event);

        return $this->bindingKey($event->getBindingDataType(), $event->getBindingId());
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): SaleTriggered
    {
        if (!$event instanceof SaleTriggered) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . SaleTriggered::class . ' only.'));
        }

        return $event;
    }
}
