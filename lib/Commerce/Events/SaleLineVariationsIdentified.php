<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * The variations an earlier order's lines sold, read from the store after
 * Siren recorded the sale against the parent products.
 *
 * Siren once kept a variation's sale line on its parent product. A store
 * reads its own orders and names, for each line that sold a variation, the
 * order line, the parent product and the variation, so the recorded sale's
 * lines can be moved to the variations they sold
 * ({@see \Siren\Products\Core\Services\SaleLineVariations}). It changes no
 * amount and no reward.
 */
final class SaleLineVariationsIdentified implements Event
{
    /**
     * @param string $bindingType The order's type, such as `wc_order`, or `wc_order@property:7` once Siren Cloud took it in.
     * @param string $bindingId The store's order id.
     * @param list<array{lineId: string, productId: string, variationId: string, name: string}> $lines Each order line that sold a variation.
     */
    public function __construct(
        private readonly string $bindingType,
        private readonly string $bindingId,
        private readonly array $lines
    ) {
    }

    public function getBindingType(): string
    {
        return $this->bindingType;
    }

    public function getBindingId(): string
    {
        return $this->bindingId;
    }

    /**
     * @return list<array{lineId: string, productId: string, variationId: string, name: string}>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    public static function getId(): string
    {
        return 'sale_line_variations_identified';
    }
}
