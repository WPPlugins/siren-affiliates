<?php

namespace Siren\StoreRecords\Core\Support;

/**
 * The columns every identity table shares, and the values that mean "none".
 *
 * Siren keeps its own record of things stores also own, such as coupons,
 * and later products and customers. Each kind is a Siren record plus an
 * identity table, `{kind}Identities`, that links the record to any number of
 * store copies. One identity is one store's copy: a Property, an integration,
 * the store's own id, and whether the store deleted it. The coupon design's
 * section "Shared with the product and customer databases" sets these
 * columns and their names for every kind.
 *
 * The key columns hold 0 and the empty string for "none", never NULL, because
 * a unique index lets any number of NULLs through. Property 0 is a standalone
 * install, or every Property for an identity carried over from older, wider
 * data. An empty integration is every integration. The store's own id is the
 * one exception: it is NULL until Siren learns it, so the platform key holds
 * only for identities that have one, and any number of identities at one
 * store can wait for theirs.
 */
final class StoreIdentityFields
{
    public const ID = 'id';
    public const PROPERTY_ID = 'propertyId';
    public const INTEGRATION = 'integration';
    public const PLATFORM_ID = 'platformId';
    public const DELETED = 'deleted';
    public const DATE_CREATED = 'dateCreated';
    public const DATE_MODIFIED = 'dateModified';

    /** Property 0: a standalone install, or every Property. */
    public const EVERY_PROPERTY = 0;

    /** No integration: every integration. */
    public const EVERY_INTEGRATION = '';

    /**
     * The longest integration id. Integrations name themselves with short ids
     * such as `wc`, `edd` or `shopify`.
     */
    public const INTEGRATION_LENGTH = 50;

    /**
     * The longest store id. Stores use numbers, `promo_…` and `prod_…` ids,
     * and Shopify's `gid://…` ids, which outgrow the mappings table's 32.
     */
    public const PLATFORM_ID_LENGTH = 191;

    /**
     * The unique index on `(orgId, propertyId, integration, platformId)`.
     * Index names belong to their table, so every identity table uses this one.
     */
    public const PLATFORM_KEY_INDEX = 'platformKey';

    /**
     * The store's id as stored: NULL when Siren doesn't know it yet, so an
     * empty value never takes the platform key.
     *
     * @param mixed $platformId
     */
    public static function platformIdOrNull($platformId): ?string
    {
        if ($platformId === null) {
            return null;
        }

        $platformId = trim((string) $platformId);

        return $platformId === '' ? null : $platformId;
    }
}
