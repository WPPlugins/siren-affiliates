<?php

namespace Siren\Products\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastore;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastore;
use Siren\Products\Core\Interfaces\ProductPropertyScope;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Products\Core\Models\TransactionDetailProduct;
use Siren\Products\Core\Support\ProductTypeNames;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Moves an earlier sale's lines from a parent product to the variations the
 * order says they sold.
 *
 * Siren once kept a variation's sale line on its parent product. The store
 * names each order line that sold a variation: the order line's id, the
 * parent product, the variation and the line's name. A recorded line is
 * matched to one of them only when the match can't be wrong:
 *
 * 1. by the order line id the recorded line kept (`lineId`),
 * 2. else by name, when one order line and one recorded line of the sale
 *    share it,
 * 3. else by product, when one order line and one recorded line of the sale
 *    name the same parent.
 *
 * A matched line links to the variation's listing, created under its parent
 * when Siren doesn't know it yet, and keeps the variation as its `productId`
 * and the parent as its `parentProductId`. A line it can't match stays on
 * the parent. A line linked to some other product, such as one a merchant
 * moved by hand, is left alone.
 *
 * It writes the links and the line attributes straight to their datastores
 * and announces nothing, so no activity or note is dated today for an old
 * sale, and no amount or reward changes. Running it again changes nothing.
 */
class SaleLineVariations
{
    /** The line types that sell a product. */
    public const PRODUCT_LINE_TYPES = ['product', 'subscription'];

    public const LINE_ID_KEY = 'lineId';
    public const PRODUCT_ID_KEY = 'productId';

    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDetailDatastore $details,
        protected TransactionDetailAttributeDatastore $attributes,
        protected TransactionDetailProductDatastore $links,
        protected ProductIdentityDatastore $identities,
        protected ProductRecordService $records,
        protected UnitOfWork $unitOfWork,
        protected LoggerStrategy $logger,
        protected ?ProductPropertyScope $properties = null
    ) {
    }

    /**
     * Moves the lines of the sale recorded for one order to the variations
     * they sold. Answers how many lines it moved: none for an order Siren
     * recorded no sale for, or whose lines are already on their variations.
     *
     * @param string $bindingType The order's type, such as `wc_order` or `wc_order@property:7`.
     * @param list<array{lineId: string, productId: string, variationId: string, name: string}> $orderLines Each order line that sold a variation.
     * @throws DatastoreErrorException
     */
    public function relinkOrder(string $bindingType, string $bindingId, array $orderLines): int
    {
        $integration = ProductTypeNames::ofOrderType($bindingType);
        $orderLines = self::clean($orderLines);

        if ($integration === null || $orderLines === [] || trim($bindingId) === '') {
            return 0;
        }

        try {
            $transactionId = $this->mappings->getByExternalId(trim($bindingId), $bindingType, 'transaction')->getLocalId();
        } catch (RecordNotFoundException $e) {
            // An order Siren recorded no sale for has nothing to move.
            return 0;
        }

        $lines = array_values(array_filter(
            $this->details->getDetailsForTransactionId($transactionId),
            fn(TransactionDetail $detail) => in_array($detail->getType(), self::PRODUCT_LINE_TYPES, true)
        ));

        if ($lines === []) {
            return 0;
        }

        $fallbackPropertyId = ForwardedBinding::propertyOf($bindingType) ?? $this->properties?->writePropertyId() ?? 0;

        return $this->unitOfWork->run(function () use ($lines, $orderLines, $integration, $fallbackPropertyId): int {
            $recorded = array_map(fn(TransactionDetail $line) => $this->describe($line), $lines);
            $moved = 0;

            foreach ($recorded as $line) {
                $match = self::match($line, $recorded, $orderLines);

                if ($match !== null && $this->move($line, $match, $integration, $fallbackPropertyId)) {
                    $moved++;
                }
            }

            return $moved;
        });
    }

    /**
     * One recorded line, with what it kept of its order line and its
     * current product link.
     *
     * @return array{detail: TransactionDetail, lineId: string|null, productId: string|null, link: TransactionDetailProduct|null, listing: ProductIdentity|null}
     * @throws DatastoreErrorException
     */
    protected function describe(TransactionDetail $line): array
    {
        $link = $this->linksOf($line->getId())[0] ?? null;
        $listing = null;

        if ($link !== null && $link->getProductIdentityId() !== null) {
            try {
                $found = $this->identities->find($link->getProductIdentityId());
                $listing = $found instanceof ProductIdentity ? $found : null;
            } catch (RecordNotFoundException $e) {
                $listing = null;
            }
        }

        return [
            'detail' => $line,
            'lineId' => $this->text($line->getId(), self::LINE_ID_KEY),
            'productId' => $this->text($line->getId(), self::PRODUCT_ID_KEY) ?? ($listing === null ? null : (string) $listing->getPlatformId()),
            'link' => $link,
            'listing' => $listing,
        ];
    }

    /**
     * The links of one sale line to its products.
     *
     * @return list<TransactionDetailProduct>
     * @throws DatastoreErrorException
     */
    protected function linksOf(int $detailId): array
    {
        return array_values(array_filter(
            $this->links->andWhere([['column' => 'transactionDetailId', 'operator' => '=', 'value' => $detailId]], 1),
            fn($row) => $row instanceof TransactionDetailProduct
        ));
    }

    /**
     * The order line a recorded line sold, when only one can be.
     *
     * @param array{detail: TransactionDetail, lineId: string|null, productId: string|null, link: TransactionDetailProduct|null, listing: ProductIdentity|null} $line
     * @param list<array{detail: TransactionDetail, lineId: string|null, productId: string|null, link: TransactionDetailProduct|null, listing: ProductIdentity|null}> $recorded Every product line of the sale.
     * @param list<array{lineId: string, productId: string, variationId: string, name: string}> $orderLines
     * @return array{lineId: string, productId: string, variationId: string, name: string}|null
     */
    protected static function match(array $line, array $recorded, array $orderLines): ?array
    {
        if ($line['lineId'] !== null) {
            return self::only(array_filter($orderLines, fn(array $orderLine) => $orderLine['lineId'] === $line['lineId']));
        }

        $name = $line['detail']->getName();

        if ($name !== '') {
            $byName = self::only(array_filter($orderLines, fn(array $orderLine) => $orderLine['name'] === $name));
            $sameName = array_filter($recorded, fn(array $other) => $other['detail']->getName() === $name);

            if ($byName !== null && count($sameName) === 1) {
                return $byName;
            }
        }

        $productId = $line['productId'];

        if ($productId === null) {
            return null;
        }

        $byProduct = self::only(array_filter($orderLines, fn(array $orderLine) => $orderLine['productId'] === $productId || $orderLine['variationId'] === $productId));
        $sameProduct = array_filter($recorded, fn(array $other) => $other['productId'] === $productId);

        return $byProduct !== null && count($sameProduct) === 1 ? $byProduct : null;
    }

    /**
     * Links the line to its variation and keeps the variation on the line.
     * Answers whether the link changed.
     *
     * @param array{detail: TransactionDetail, lineId: string|null, productId: string|null, link: TransactionDetailProduct|null, listing: ProductIdentity|null} $line
     * @param array{lineId: string, productId: string, variationId: string, name: string} $orderLine
     * @throws DatastoreErrorException
     */
    protected function move(array $line, array $orderLine, string $integration, int $fallbackPropertyId): bool
    {
        $listing = $line['listing'];
        $link = $line['link'];

        // A line linked by hand to something other than the parent or the
        // variation keeps that link.
        if ($listing !== null && !in_array((string) $listing->getPlatformId(), [$orderLine['productId'], $orderLine['variationId']], true)) {
            return false;
        }

        if ($link !== null && $listing === null) {
            return false;
        }

        $variation = $this->records->ensure(
            $listing?->getPropertyId() ?? $fallbackPropertyId,
            $listing?->getIntegration() ?? $integration,
            $orderLine['variationId'],
            $line['detail']->getName(),
            '',
            false,
            $orderLine['productId'],
            // A listing the back-fill makes is announced to nothing, so no
            // merge suggestion is written for an old sale.
            false
        );

        if ($variation === null) {
            return false;
        }

        $detailId = $line['detail']->getId();
        $this->keep($detailId, self::PRODUCT_ID_KEY, $orderLine['variationId']);
        $this->keep($detailId, ProductSaleLinks::PARENT_ID_KEY, $orderLine['productId']);

        if ($link !== null && $link->getProductIdentityId() === $variation->getId()) {
            return false;
        }

        if ($link === null) {
            $this->links->create([
                'transactionDetailId' => $detailId,
                'productId' => $variation->getProductId(),
                'productIdentityId' => $variation->getId(),
            ]);
        } else {
            $this->links->update($link->getId(), [
                'productId' => $variation->getProductId(),
                'productIdentityId' => $variation->getId(),
            ]);
        }

        return true;
    }

    /**
     * Writes one line attribute when it differs.
     *
     * @throws DatastoreErrorException
     */
    protected function keep(int $detailId, string $key, string $value): void
    {
        if ($this->text($detailId, $key) === $value) {
            return;
        }

        // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
        $this->attributes->deleteWhere([
            ['column' => 'transactionDetailId', 'operator' => '=', 'value' => $detailId],
            ['column' => 'detailKey', 'operator' => '=', 'value' => $key],
        ]);
        $this->attributes->create(['transactionDetailId' => $detailId, 'detailKey' => $key, 'value' => $value]);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function text(int $detailId, string $key): ?string
    {
        $value = $this->attributes->getAttributeValue($detailId, $key);

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /**
     * The one member of a list, or null when it holds none or several.
     *
     * @template T
     * @param array<array-key, T> $list
     * @return T|null
     */
    protected static function only(array $list)
    {
        return count($list) === 1 ? array_values($list)[0] : null;
    }

    /**
     * The order lines that name a line, a parent and a different variation.
     *
     * @param array<array-key, mixed> $orderLines
     * @return list<array{lineId: string, productId: string, variationId: string, name: string}>
     */
    public static function clean(array $orderLines): array
    {
        $clean = [];

        foreach ($orderLines as $orderLine) {
            if (!is_array($orderLine)) {
                continue;
            }

            $text = fn(string $key): string => is_scalar($orderLine[$key] ?? null) ? trim((string) $orderLine[$key]) : '';
            $values = ['lineId' => $text('lineId'), 'productId' => $text('productId'), 'variationId' => $text('variationId'), 'name' => $text('name')];

            if ($values['productId'] === '' || in_array($values['variationId'], ['', '0', $values['productId']], true)) {
                continue;
            }

            $clean[] = $values;
        }

        return $clean;
    }
}
