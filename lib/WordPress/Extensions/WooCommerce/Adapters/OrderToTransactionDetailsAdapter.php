<?php

namespace Siren\WordPress\Extensions\WooCommerce\Adapters;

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
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TermProvider $termProvider;

    public function __construct(
        FloatToIntPriceAdapter $priceAdapter,
        MappingDatastore       $mappings,
        LoggerStrategy         $logger,
        TermProvider           $termProvider
    )
    {
        $this->mappings = $mappings;
        $this->priceAdapter = $priceAdapter;
        $this->logger = $logger;
        $this->termProvider = $termProvider;
    }


    public function toArray($orderId)
    {
        return $this->toArrayFromOrder(new WC_Order($orderId));
    }

    public function toArrayFromOrder(WC_Order $order): array
    {
        $result = [];
        $currency = get_woocommerce_currency();

        $shippingTotal = $this->priceAdapter->toInt($order->get_shipping_total());
        if ($shippingTotal > 0) {
            $result[] = [
                'name' => 'Shipping',
                'description' => 'Shipping Fees',
                'type' => 'shipping',
                'value' => $shippingTotal,
                'quantity' => 1,
                'units' => $currency,
                'externalId' => null
            ];
        }

        $totalTax = $this->priceAdapter->toInt($order->get_total_tax());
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

        $discount = $this->priceAdapter->toInt($order->get_discount_total());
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
            $total = $this->priceAdapter->toInt($item->get_subtotal());
            $product = $item->get_product();
            if ($product && $total > 0) {
                $categories = $this->termProvider->getSlugs($item->get_product_id(), 'product_cat');
                $type = class_exists(WC_Subscriptions_Product::class) && WC_Subscriptions_Product::is_subscription($product) ? 'subscription' : 'product';

                //TODO: MAYBE WE SHOULD REFACTOR THESE ARRAYS INTO PROPER OBJECTS. SEE TRANSACTION DETAIL FLOW.
                $result[] = [
                    'name' => $item->get_name(),
                    'externalId' => $product->get_id(),
                    'description' => $item->get_quantity() . ' X Product ' . $item->get_name(),
                    'type' => $type,
                    'value' => $total / $item->get_quantity(),
                    'quantity' => $item->get_quantity(),
                    'units' => $currency,
                    'attributes' => [
                        'collaborators' => $this->getProductCollaborators($item->get_product_id()),
                        'categories' => $categories,
                        'sku' => $product->get_sku() ? $product->get_sku() : null
                    ]
                ];
            }
        }

        $fees = $order->get_fees();

        foreach ($fees as $item) {
            $total = $this->priceAdapter->toInt($item->get_total());
            if ($total > 0) {
                $result[] = [
                    'name' => $item->get_name(),
                    'description' => $item->get_name(),
                    'type' => 'fee',
                    'value' => $total,
                    'quantity' => 1,
                    'units' => $currency,
                    'attributes' => [
                        'sku' => null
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
                        $signupFee = $this->priceAdapter->toInt(WC_Subscriptions_Product::get_sign_up_fee($product));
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
    protected function getProductCollaborators($productId): array
    {
        try {
            return Arr::pluck($this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'wc_product']
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }
}