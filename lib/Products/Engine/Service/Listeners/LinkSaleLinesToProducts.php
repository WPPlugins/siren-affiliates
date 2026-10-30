<?php

namespace Siren\Products\Engine\Service\Listeners;

use Siren\Products\Core\Support\ProductTypeNames;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Products\Core\Interfaces\ProductPropertyScope;
use Siren\Products\Core\Services\ProductSaleLinks;
use Siren\Transactions\Core\Events\TransactionLinesRecorded;

/**
 * Links each line of a recorded sale to the Siren product it sold and the
 * store listing it sold through.
 *
 * Every sale reaches the transaction writer: a WordPress store's, one a
 * connected site forwards, an inbound webhook's and one sent to the REST
 * API. So every sale line that names a product is linked, and a product
 * Siren hasn't heard of yet is created from the line. A link that fails is
 * logged and never undoes the sale.
 *
 * The listing is kept at the store the sale came from: the store a forwarded
 * order type names (`shopify_order@property:7`), or else the store the
 * request writes for, which Siren also stamped on the transaction. A sale
 * sent with an API key bound to one store has a plain order type, so its
 * listings land at the key's store. With neither, the listing is kept for
 * every store (Property 0).
 *
 * @implements CanHandle<TransactionLinesRecorded>
 */
class LinkSaleLinesToProducts implements CanHandle
{
    public function __construct(
        protected ProductSaleLinks $links,
        protected UnitOfWork $unitOfWork,
        protected LoggerStrategy $logger,
        protected ?ProductPropertyScope $properties = null
    ) {
    }

    /**
     * @param TransactionLinesRecorded $event
     */
    public function handle(Event $event): void
    {
        $bindingType = $event->getBindingDataType();
        $integration = $bindingType === null ? null : self::integrationOf($bindingType);

        if ($integration === null) {
            return;
        }

        $propertyId = ForwardedBinding::propertyOf((string) $bindingType) ?? $this->properties?->writePropertyId() ?? 0;

        foreach ($event->getLines() as $recorded) {
            try {
                // Its own unit, so a link that fails undoes only itself, even
                // inside the unit that recorded a forwarded sale.
                $this->unitOfWork->run(fn() => $this->links->link($recorded['detailId'], $recorded['line'], $propertyId, $integration));
            } catch (\Throwable $e) {
                $this->logger->warning('Siren could not link a sale line to its product: ' . $e->getMessage(), [
                    'transactionDetailId' => $recorded['detailId'],
                ]);
            }
        }
    }

    /**
     * The integration an order type names: `wc` for `wc_order`,
     * `shopify` for `shopify_order@property:7`, `gf` for `gf_form`. Every
     * sale's type is its source and a kind of record.
     */
    public static function integrationOf(string $bindingType): ?string
    {
        return ProductTypeNames::ofOrderType($bindingType);
    }
}
