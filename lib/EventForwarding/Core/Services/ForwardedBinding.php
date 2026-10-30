<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Mappings\Core\Models\Mapping;

/**
 * Keeps the platform records of one Property apart from another's.
 *
 * Mappings are keyed by organization, not by Property. Two stores connected
 * to one organization can both have a WooCommerce order 1042, and without
 * this the second store's sale would be taken for a repeat of the first's,
 * and a refund on one store would cancel the other's sale.
 *
 * So Cloud qualifies the binding type of an event that came from a Property:
 * `wc_order` from Property 5 is recorded as `wc_order@property:5`. The site
 * always sends the plain type, and an event with no Property, such as one
 * sent with an organization-wide API key, keeps the plain type.
 *
 * The same qualifier keeps a store's order reference apart in the credit
 * ledger's keys. Lookups try the qualified form first and the plain form
 * second, so records written before a site connected are still found. A
 * site that reads its mappings from Cloud follows the same rule.
 */
final class ForwardedBinding
{
    /** What separates the type from the Property it came from. */
    public const PROPERTY_SEPARATOR = '@property:';

    /**
     * The mapping type of a platform's own user, such as a WordPress user on
     * a WordPress site. On Siren Cloud it names a Cloud account.
     */
    public const USER_TYPE = 'user';

    /**
     * The mapping type Cloud links a connected site's WordPress users under,
     * qualified by the site's Property (`wordpress_user@property:5`). A
     * connected site sends its users as `wordpress_user`, and migration
     * copies its `user` links under this name, so a WordPress user id never
     * matches a Cloud account.
     */
    public const SITE_USER_TYPE = 'wordpress_user';

    /**
     * The mapping type, qualified by a Property (`created@property:5`), that
     * Cloud records on an opportunity it opened while taking in that
     * Property's event. Only the store that opened an opportunity may link
     * its customer to it or merge it (see
     * {@see ForwardedCustomerOpportunity::belongsToThisStore()}).
     */
    public const CREATED_TYPE = 'created';

    /**
     * The longest binding type a sender may send, leaving room in the
     * mapping's type column for the Property qualifier.
     */
    public const TYPE_MAX_LENGTH = Mapping::EXTERNAL_TYPE_MAX_LENGTH - 32;

    /**
     * The binding type as Cloud records it for a Property.
     */
    public static function qualify(string $bindingType, ?int $propertyId): string
    {
        return $propertyId === null ? $bindingType : $bindingType . self::PROPERTY_SEPARATOR . $propertyId;
    }

    /**
     * The mapping type the user id in an event names.
     *
     * An event a connected site forwarded names the site's WordPress user,
     * which Cloud links as {@see SITE_USER_TYPE} in the site's Property. Any
     * other event names the platform's own user, {@see USER_TYPE}. A user is
     * looked up under exactly this type, never through {@see candidates()}:
     * stores keep to their own data, so a site's user id matches only its
     * own Property's links, and never a Cloud account.
     */
    public static function userType(?int $propertyId): string
    {
        return $propertyId === null ? self::USER_TYPE : self::qualify(self::SITE_USER_TYPE, $propertyId);
    }

    /**
     * The binding type as a site knows it, with any Property qualifier
     * taken off. A site that reads its mappings from Cloud sees qualified
     * types, and sends them back plain.
     */
    public static function unqualify(string $bindingType): string
    {
        return (string) preg_replace('/' . preg_quote(self::PROPERTY_SEPARATOR, '/') . '\d+$/', '', $bindingType);
    }

    /**
     * The Property a qualified type or reference names, or null for a plain one.
     */
    public static function propertyOf(string $qualified): ?int
    {
        if (preg_match('/' . preg_quote(self::PROPERTY_SEPARATOR, '/') . '(\d+)$/', $qualified, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    /** What marks a type as one source's own, such as `coupon@source:shopify`. */
    public const SOURCE_SEPARATOR = '@source:';

    /**
     * Whether a type belongs to one inbound source on one Property, such as
     * `coupon@source:shopify@property:7`. Such a type is its own namespace: the
     * same code under the same source on another Property is another record.
     */
    public static function isSourceScoped(string $type): bool
    {
        return str_contains($type, self::SOURCE_SEPARATOR);
    }

    /**
     * A condition group that matches a plain type and that type qualified by
     * any Property, for lookups that span every namespace, such as finding a
     * coupon code whichever store created it.
     *
     * @return array{type: string, clauses: array<int, array{column: string, operator: string, value: string}>}
     */
    public static function anyPropertyGroup(string $column, string $plainType): array
    {
        return [
            'type' => 'OR',
            'clauses' => [
                ['column' => $column, 'operator' => '=', 'value' => $plainType],
                ['column' => $column, 'operator' => 'LIKE', 'value' => addcslashes($plainType, '%_\\') . self::PROPERTY_SEPARATOR . '%'],
            ],
        ];
    }

    /**
     * Like {@see anyPropertyGroup()}, and also every source's namespace of the
     * type: `coupon` matches `coupon`, `coupon@property:5`, `coupon@source:wc`
     * and `coupon@source:wc@property:5`. A type that already names a source
     * matches that source's namespace only.
     *
     * @return array{type: string, clauses: array<int, array{column: string, operator: string, value: string}>}
     */
    public static function anyNamespaceGroup(string $column, string $plainType): array
    {
        $group = self::anyPropertyGroup($column, $plainType);

        if (!self::isSourceScoped($plainType)) {
            $group['clauses'][] = ['column' => $column, 'operator' => 'LIKE', 'value' => addcslashes($plainType, '%_\\') . self::SOURCE_SEPARATOR . '%'];
        }

        return $group;
    }

    /**
     * The types to look a record up under, best match first: the qualified
     * type, then the plain one for a record written before the site
     * connected or by a writer that does not qualify. A plain type has only
     * itself.
     *
     * Every lookup that matches a binding type against mappings goes through
     * this, so a qualified event still finds a plain mapping.
     *
     * @return string[]
     */
    public static function candidates(string $type): array
    {
        $plain = self::unqualify($type);

        return $plain === $type ? [$type] : [$type, $plain];
    }

    /**
     * The types to look up a mapping of another kind under, such as a
     * product's `wc_product`, for an event whose binding type names a
     * Property: qualified by that Property first, then plain.
     *
     * @return string[]
     */
    public static function candidatesLike(string $type, string $qualifiedSibling): array
    {
        $propertyId = self::propertyOf($qualifiedSibling);

        return $propertyId === null ? [$type] : [self::qualify($type, $propertyId), $type];
    }
}
