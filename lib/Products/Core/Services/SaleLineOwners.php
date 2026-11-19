<?php

namespace Siren\Products\Core\Services;

use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\PlainProductOwnersFallback;
use Siren\Products\Core\Support\ProductTypeNames;
use Siren\Transactions\Core\Models\TransactionDetailAttribute;

/**
 * Names the owners of each line of a sale Siren records, from its own
 * product records, the same way for every store.
 *
 * A program can count only the lines its collaborator owns
 * ({@see \Siren\Incentives\Service\TransactionDetailFilters\IncludeLineItems}).
 * It reads them from each stored line's `collaborators` attribute, which is
 * written here and nowhere else: as every sale is recorded, each line that
 * names a product takes that product's owners from
 * {@see ProductOwnerLookup::ownersOfLines()}, which reads the same records
 * the "Collaborator Product Sold" trigger engages them from. So the owners a
 * sale engages are the owners its lines pay, and a stored line keeps the
 * owners it had when it sold.
 *
 * Whatever owners a store sent on a line are replaced. A line whose product
 * has no owner names an empty list, which is stored as no owner, and a line
 * that names no product keeps none. A sale whose order type names no store
 * is left as it came, since there are no records to read for it.
 *
 * The order type names the store: its integration, such as `wc` for
 * `wc_order` or `ld` for `ld_transaction`, and its Property, such as 7 for
 * `shopify_order@property:7`, the way Siren links the sale's lines to its
 * products ({@see \Siren\Products\Engine\Service\Listeners\LinkSaleLinesToProducts}).
 */
class SaleLineOwners
{
    /** The line attribute that names a product line's owners. */
    public const ATTRIBUTE = 'collaborators';

    public function __construct(
        protected ProductOwnerLookup $lookup,
        protected PlainProductOwnersFallback $fallback
    ) {
    }

    /**
     * The sale's lines, each naming its owners, for a sale of this order type.
     *
     * @param string|null $orderType The sale's order type, such as `wc_order` or `medusa_order@property:4`.
     * @param array<array-key, mixed> $lines
     * @return array<array-key, mixed>
     */
    public function forOrderType(?string $orderType, array $lines): array
    {
        $integration = $orderType === null ? null : ProductTypeNames::ofOrderType($orderType);

        if ($integration === null) {
            return $lines;
        }

        return $this->stamp($integration, ForwardedBinding::propertyOf((string) $orderType), $lines);
    }

    /**
     * The sale's lines, each naming its owners.
     *
     * @param string $integration The store's integration, such as `wc` or `shopify`.
     * @param int|null $propertyId The sale's Property, or null on a WordPress install.
     * @param array<array-key, mixed> $lines
     * @return array<array-key, mixed>
     */
    public function stamp(string $integration, ?int $propertyId, array $lines): array
    {
        $allowWide = $propertyId !== null && $this->fallback->allows($integration, $propertyId);
        $owners = $this->lookup->ownersOfLines($integration, $propertyId, $lines, $allowWide);

        foreach ($lines as $key => $line) {
            if (!is_array($line)) {
                continue;
            }

            $attributes = is_array($line['attributes'] ?? null) ? $line['attributes'] : null;

            if (isset($owners[$key])) {
                $lines[$key]['attributes'] = [self::ATTRIBUTE => self::storable($owners[$key])] + ($attributes ?? []);
            } elseif ($attributes !== null && array_key_exists(self::ATTRIBUTE, $attributes)) {
                unset($attributes[self::ATTRIBUTE]);
                $lines[$key]['attributes'] = $attributes;
            }
        }

        return $lines;
    }

    /**
     * As many owner ids as fit the attribute column once stored as JSON.
     * Every write caps a product's owners well below that, so this only
     * trims owners written some other way.
     *
     * @param list<int> $owners
     * @return list<int>
     */
    protected static function storable(array $owners): array
    {
        while ($owners !== [] && strlen((string) json_encode($owners)) > TransactionDetailAttribute::VALUE_LENGTH) {
            array_pop($owners);
        }

        return $owners;
    }
}
