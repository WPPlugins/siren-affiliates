<?php

namespace Siren\WordPress\Extensions\WooCommerce\Adapters;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Terms\Interfaces\TermProvider;
use WC_Order;
use WC_Subscriptions_Product;

class OrderToTransactionDetailsAdapter
{
    protected FloatToIntPriceAdapter $priceAdapter;
    /** Resolves the store currency's definition, which the prices are stored through. Without it prices are read in hundredths. */
    protected ?CurrencyProviderService $currencies;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TermProvider $termProvider;

    public function __construct(
        FloatToIntPriceAdapter $priceAdapter,
        MappingDatastore       $mappings,
        LoggerStrategy         $logger,
        TermProvider           $termProvider,
        ?CurrencyProviderService $currencies = null
    )
    {
        $this->mappings = $mappings;
        $this->priceAdapter = $priceAdapter;
        $this->logger = $logger;
        $this->termProvider = $termProvider;
        $this->currencies = $currencies;
    }


    public function toArray($orderId)
    {
        return $this->toArrayFromOrder(new WC_Order($orderId));
    }

    public function toArrayFromOrder(WC_Order $order): array
    {
        $result = [];
        $currency = get_woocommerce_currency();
        // Prices are stored through the store currency's own definition.
        $definition = $this->currencies?->resolveCurrency((string) $currency);

        $shippingTotal = $this->priceAdapter->toInt($order->get_shipping_total(), $definition);
        if ($shippingTotal > 0) {
            $shippingLineId = self::shippingLineId($order);
            $result[] = [
                'name' => 'Shipping',
                'description' => 'Shipping Fees',
                'type' => 'shipping',
                'value' => $shippingTotal,
                'quantity' => 1,
                'units' => $currency,
                'externalId' => null,
            ] + ($shippingLineId === null ? [] : [
                // A refund of shipping names a shipping line by this id. See
                // RefundTransformerService.
                'attributes' => ['lineId' => $shippingLineId],
            ]);
        }

        $totalTax = $this->priceAdapter->toInt($order->get_total_tax(), $definition);
        if ($totalTax > 0) {
            $result[] = [
                'name' => 'Taxes',
                'description' => 'Total taxes',
                'type' => 'tax',
                'value' => $totalTax,
                'quantity' => 1,
                'units' => $currency,
                'externalId' => null
            ];
        }

        $discount = $this->priceAdapter->toInt($order->get_discount_total(), $definition);
        if ($discount > 0) {
            $result[] = [
                'name' => 'Discount',
                'description' => 'Discount Total',
                'type' => 'discount',
                'value' => $discount * -1,
                'quantity' => 1,
                'units' => $currency,
                'externalId' => null
            ];
        }

        $lineItems = $order->get_items();

        foreach ($lineItems as $id => $item) {
            // Use pre-discount subtotal; the order-level discount is recorded
            // as a separate negative line above, so using post-discount totals
            // here would subtract the discount twice.
            $total = $this->priceAdapter->toInt($item->get_subtotal(), $definition);
            $product = $item->get_product();
            if ($product && $total > 0) {
                $categories = $this->termProvider->getSlugs($item->get_product_id(), 'product_cat');
                $type = class_exists(WC_Subscriptions_Product::class) && WC_Subscriptions_Product::is_subscription($product) ? 'subscription' : 'product';

                $parentId = (int) $item->get_product_id();
                $variationId = method_exists($item, 'get_variation_id') ? (int) $item->get_variation_id() : 0;
                $lineProductId = $variationId ?: ($parentId ?: (int) $product->get_id());

                //TODO: MAYBE WE SHOULD REFACTOR THESE ARRAYS INTO PROPER OBJECTS. SEE TRANSACTION DETAIL FLOW.
                $result[] = [
                    'name' => $item->get_name(),
                    'externalId' => $lineProductId,
                    'description' => $item->get_quantity() . ' X Product ' . $item->get_name(),
                    'type' => $type,
                    'value' => $total / $item->get_quantity(),
                    'quantity' => $item->get_quantity(),
                    'units' => $currency,
                    'attributes' => [
                        // A variation may override its parent's owners. Most
                        // stores keep owners on the parent, so an unowned
                        // variation inherits them.
                        'collaborators' => $this->getProductCollaborators($lineProductId, $parentId),
                        'categories' => $categories,
                        'sku' => $product->get_sku() ? $product->get_sku() : null,
                        // A variation's parent product, which its owners
                        // fall back to and the product screens group it by.
                        'parentProductId' => $variationId && $parentId ? (string) $parentId : null,
                        // The order line's own id, which a refund names the
                        // line by. See RefundTransformerService.
                        'lineId' => $item->get_id() ? (string) $item->get_id() : null,
                        // The product the line sold, the variation when it
                        // names one, as externalId above. The stored line
                        // keeps it because a moved line has no event to
                        // carry externalId through, and the move links the
                        // line to its product by it.
                        'productId' => (string) $lineProductId,
                    ]
                ];
            }
        }

        $fees = $order->get_fees();

        foreach ($fees as $item) {
            $total = $this->priceAdapter->toInt($item->get_total(), $definition);
            if ($total > 0) {
                $result[] = [
                    'name' => $item->get_name(),
                    'description' => $item->get_name(),
                    'type' => 'fee',
                    'value' => $total,
                    'quantity' => 1,
                    'units' => $currency,
                    'attributes' => [
                        'sku' => null,
                        // The fee line's own id, which a refund names the
                        // fee by. See RefundTransformerService.
                        'lineId' => $item->get_id() ? (string) $item->get_id() : null,
                    ]
                ];
            }
        }

        if (function_exists('wcs_order_contains_subscription')) {
            if (wcs_order_contains_subscription($order) && !wcs_order_contains_renewal($order)) {
                foreach ($order->get_items() as $item_id => $item) {
                    $product = $item->get_product();
                    // Check if the product is a subscription product. 
                    if ($product && WC_Subscriptions_Product::is_subscription($product)) {
                        $categories = $this->termProvider->getSlugs($item->get_product_id(), 'product_cat');

                        // Get the signup fee for the subscription product
                        $signupFee = $this->priceAdapter->toInt(WC_Subscriptions_Product::get_sign_up_fee($product), $definition);
                        if ($signupFee > 0) {
                            $result[] = [
                                'name' => $product->get_name() . ' - Signup Fee',
                                'description' => 'Signup Fee for product ' . $product->get_name(),
                                'type' => 'fee',
                                'value' => $signupFee,
                                'quantity' => 1,
                                'units' => $currency,
                                'attributes' => [
                                    'collaborators' => $this->getProductCollaborators($item->get_product_id()),
                                    'categories' => $categories,
                                    'sku' => $product->get_sku() ? $product->get_sku() : null
                                ]
                            ];
                        }
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Gets the collaborators for the provided product ID
     *
     * @param $productId
     * @return array
     */
    protected function getProductCollaborators(int|string $productId, int|string $parentProductId = 0): array
    {
        try {
            $owners = Arr::pluck($this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'wc_product']
            ]), 'localId');

            if ($owners !== [] || !$parentProductId || (string) $parentProductId === (string) $productId) {
                return $owners;
            }

            return Arr::pluck($this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $parentProductId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'wc_product']
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * The id the order's shipping line is recorded under.
     *
     * Siren records an order's shipping as one line, whatever the number of
     * shipping methods, so the line takes the id of the order's first shipping
     * item. A refund of any of the order's shipping names that same id.
     *
     * @param object $order A WC_Order.
     */
    public static function shippingLineId(object $order): ?string
    {
        if (!method_exists($order, 'get_shipping_methods')) {
            return null;
        }

        $methods = $order->get_shipping_methods();

        if (!is_array($methods)) {
            return null;
        }

        foreach ($methods as $method) {
            if (is_object($method) && method_exists($method, 'get_id') && $method->get_id()) {
                return (string) $method->get_id();
            }
        }

        return null;
    }
}
