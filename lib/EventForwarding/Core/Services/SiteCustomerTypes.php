<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Extensions\Core\Enums\Features;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Interfaces\ReportedIntegrations;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * The mapping types a connected site may name its shoppers by.
 *
 * A WordPress site names a shopper by their WordPress user,
 * {@see ForwardedBinding::SITE_USER_TYPE}. A store on another platform has
 * no WordPress users, so it names a shopper by its own customer record,
 * `{integration}_customer`, such as `medusa_customer` for a Medusa store.
 * Cloud already reads that shape elsewhere: the customer data tools and the
 * legacy customer mirror take any `*_customer` type.
 *
 * A site may use `{integration}_customer` only for an integration it reported
 * itself running (`PUT /connect/integrations`, kept in
 * {@see ReportedIntegrations}), not as a preview, with
 * {@see Features::Customers} among the features it supports, and whose id is
 * an integration key
 * ({@see \Siren\Engagements\Core\Services\CouponAliasType::SOURCE_PATTERN}).
 * Cloud qualifies every such type with the site's Property
 * (`medusa_customer@property:5`), so a site only ever touches its own store's
 * links.
 *
 * Cloud's own inbound sources write customer links on a Property too, such as
 * `stripe_customer@property:5` for the Property's Stripe connection. Those
 * namespaces belong to Cloud, so a site's sale or customer data request
 * never names a customer of one of {@see self::CLOUD_SOURCES}, or of its test
 * integration (`stripe_test`), whatever it reported.
 *
 * A site that never reported may use its WordPress users only. A report
 * that can't be read throws {@see DatastoreErrorException} to the caller.
 * The sale factory answers it with a retryable 500 and records nothing, so
 * a short outage delays a Medusa store's sale and never records it without
 * its customer.
 *
 * The report decides what a sale may link. The customer data routes read no
 * report ({@see self::isSiteCustomerType()}), so a store reaches every link
 * an earlier sale wrote, whatever it reports later.
 */
final class SiteCustomerTypes
{
    /** What follows an integration key in its customer type: `medusa_customer`. */
    public const CUSTOMER_SUFFIX = '_customer';

    /**
     * The inbound sources whose customer links Cloud writes itself, by slug:
     * {@see \Siren\Inbound\Service\Definitions\StripeSourceDefinition::SLUG}
     * and {@see \Siren\Inbound\Service\Definitions\ShopifySourceDefinition::SLUG}.
     * A test compares it with the slugs every inbound source listener
     * registers, so a new inbound source fails that test until its slug is
     * here.
     */
    public const CLOUD_SOURCES = ['stripe', 'shopify'];

    public function __construct(protected ReportedIntegrations $reported)
    {
    }

    /**
     * Whether a type is a site customer type: `{integration}_customer` for an
     * integration key ({@see \Siren\Engagements\Core\Services\CouponAliasType::SOURCE_PATTERN})
     * that is not a Cloud source, such as `medusa_customer`. Never
     * `wordpress_user`, `stripe_customer`, `stripe_test_customer` or a
     * qualified type. It reads no report, so the customer data routes use it
     * to let a store reach links an earlier sale wrote.
     */
    public static function isSiteCustomerType(string $type): bool
    {
        if (!str_ends_with($type, self::CUSTOMER_SUFFIX)) {
            return false;
        }

        $integration = substr($type, 0, -strlen(self::CUSTOMER_SUFFIX));

        return preg_match(CouponAliasType::SOURCE_PATTERN, $integration) === 1 && !self::isCloudSource($integration);
    }

    /**
     * Whether a value is the id of an `{integration}_customer`, such as
     * `cus_01JABC`: text of 1 to {@see Mapping::EXTERNAL_ID_MAX_LENGTH}
     * characters with no space at either end. The sale codec and the
     * customer data routes both read customer ids by this one rule, so every
     * link a sale writes is one the site can export and erase.
     */
    public static function isCustomerId(mixed $id): bool
    {
        return is_string($id)
            && $id !== ''
            && strlen($id) <= Mapping::EXTERNAL_ID_MAX_LENGTH
            && trim($id) === $id;
    }

    /**
     * The customer type of an integration: `medusa_customer` for `medusa`.
     */
    public static function forIntegration(string $integration): string
    {
        return $integration . self::CUSTOMER_SUFFIX;
    }

    /**
     * Whether an integration is one of {@see self::CLOUD_SOURCES}, or the
     * test integration of one ({@see \Siren\Transactions\Core\Services\TestSaleContext::testIntegration()}):
     * true for `stripe`, `stripe_test` and `shopify`, false for `medusa`.
     * {@see \Siren\Inbound\Service\Services\ConnectedSiteCouponPlatforms}
     * reads it too, since Cloud's inbound sources also bind coupon codes
     * under their own slug.
     */
    public static function isCloudSource(string $integration): bool
    {
        foreach (self::CLOUD_SOURCES as $source) {
            if ($integration === $source || $integration === TestSaleContext::testIntegration($source)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The integrations whose customers the site on this Property may name,
     * in the order it reported them, each once: reported, not as a preview,
     * supporting {@see Features::Customers}, with an id that is an integration
     * key and not one of {@see self::CLOUD_SOURCES} or its test integration.
     * Empty when the site never reported.
     *
     * @return list<string>
     * @throws DatastoreErrorException When the report can't be read.
     */
    public function integrationsFor(int $propertyId): array
    {
        $integrations = [];

        foreach ($this->reported->forProperty($propertyId) ?? [] as $integration) {
            if (
                $integration->preview
                || !in_array(Features::Customers, $integration->supports, true)
                || preg_match(CouponAliasType::SOURCE_PATTERN, $integration->id) !== 1
                || self::isCloudSource($integration->id)
                || in_array($integration->id, $integrations, true)
            ) {
                continue;
            }

            $integrations[] = $integration->id;
        }

        return $integrations;
    }

    /**
     * Whether the site on this Property has sent its integrations report at
     * all, even an empty one. A Medusa store reports on its own call, which
     * its queue may still be retrying when its first sale arrives.
     *
     * @throws DatastoreErrorException When the report can't be read.
     */
    public function hasReported(int $propertyId): bool
    {
        return $this->reported->forProperty($propertyId) !== null;
    }

    /**
     * Whether a sale from the site on this Property may link a shopper by a
     * plain (unqualified) type: always for
     * {@see ForwardedBinding::SITE_USER_TYPE}, and for `{integration}_customer`
     * when the integration is one of {@see integrationsFor()}. Never for
     * `user` or a qualified type. The sale factory asks this, and the
     * customer data routes don't.
     *
     * @throws DatastoreErrorException When the report can't be read.
     */
    public function allows(string $type, int $propertyId): bool
    {
        if ($type === ForwardedBinding::SITE_USER_TYPE) {
            return true;
        }

        if (!str_ends_with($type, self::CUSTOMER_SUFFIX)) {
            return false;
        }

        $integration = substr($type, 0, -strlen(self::CUSTOMER_SUFFIX));

        return $integration !== '' && in_array($integration, $this->integrationsFor($propertyId), true);
    }
}
