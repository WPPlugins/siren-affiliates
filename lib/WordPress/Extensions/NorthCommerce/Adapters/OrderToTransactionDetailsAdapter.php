<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Adapters;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use North_Commerce_Db_Agent;
use North_Commerce_Db_Entity_Access;
use NorthCommerce\Db\Collections\ProductTypes;
use NorthCommerce\Models\OrderModel;
use NorthCommerce\Models\ProductModel;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;

class OrderToTransactionDetailsAdapter
{
    protected FloatToIntPriceAdapter         $priceAdapter;
    /** Resolves the store currency's definition, which the prices are stored through. */
    protected CurrencyProviderService $currencies;
    protected MappingDatastore               $mappings;
    protected LoggerStrategy                 $logger;
    protected North_Commerce_Db_Entity_Access $ea;

    public function __construct(
        FloatToIntPriceAdapter $priceAdapter,
        MappingDatastore $mappings,
        LoggerStrategy $logger,
        CurrencyProviderService $currencies
    ) {
        $this->mappings     = $mappings;
        $this->priceAdapter = $priceAdapter;
        $this->logger       = $logger;
        $this->currencies = $currencies;
        $this->ea = North_Commerce_Db_Agent::instance()->entityAccess();
    }


    public function toArray(string $orderId): array
    {
        $order = $this->ea->get('orders', ['id' => $orderId], ['expand' => 'line_items.product_variant.product,line_items.product_variant.product_variant_type']);

        $result = [];

        $currency = \North_Commerce_Settings::get_currency_code();
        // Prices are stored through the store currency's own definition.
        $definition = $this->currencies->resolveCurrency((string) $currency);

        $shippingTotal = Arr::get($order, 'shipping', 0);
        if ($shippingTotal > 0) {
            $result[] = [
                'name'        => 'Shipping',
                'description' => 'Shipping Fees',
                'type'        => 'shipping',
                'value'       => $shippingTotal,
                'quantity'    => 1,
                'units'       => $currency,
                'externalId'  => null,
            ];
        }

        $totalTax = $this->priceAdapter->toInt(Arr::get($order, 'tax', 0), $definition);
        if ($totalTax > 0) {
            $result[] = [
                'name'        => 'Taxes',
                'description' => 'Total taxes',
                'type'        => 'tax',
                'value'       => $totalTax,
                'quantity'    => 1,
                'units'       => $currency,
                'externalId'  => null,
            ];
        }

        /**
         * TODO LIST 901104481948 Determine how to calculate discount in NorthCommerce.
         *
         * Calculate discount for a specific order and use it.
         */
        $discount = 0;
        if ($discount > 0) {
            $result[] = [
                'name'        => 'Discount',
                'description' => 'Discount Total',
                'type'        => 'discount',
                'value'       => $discount * -1,
                'quantity'    => 1,
                'units'       => $currency,
                'externalId'  => null,
            ];
        }

        // Order line items.
        $lineItems = Arr::get($order, 'line_items');

        foreach ($lineItems as $id => $item) {
            $total = $this->priceAdapter->toInt(Arr::get($item, 'amount', 0), $definition);
            $variant = Arr::get($item, 'product_variant');

            if ($variant && $total > 0) {
                $productType = Arr::dot($variant, 'product_variant_type.slug');
                $productId   = Arr::get($variant, 'id');
                $productName = Arr::dot($variant, 'product.name');
                $quantity = Arr::get($item, 'quantity', 0);
                $productSku  = Arr::get($variant, 'sku');

                $isSubscriptionProduct = ProductTypes::subscription()->slug === $productType || ProductTypes::paymentPlan()->slug === $productType;

                if ($quantity > 0) {

                    $productCollaborators = $this->getProductCollaborators($productId);
                    $productCategories    = $this->getProductCategories($productId);

                    $result[] = [
                        'name'        => $productName,
                        'externalId'  => $productId,
                        'description' => $quantity.' X Product '.$productName,
                        'type'        => 'product',
                        'value'       => $total / $quantity,
                        'quantity'    => $quantity,
                        'units'       => $currency,
                        'attributes'  => [
                            'collaborators' => $productCollaborators,
                            'categories'    => $productCategories,
                            'sku'           => $productSku,
                        ],
                    ];

                    if ($isSubscriptionProduct) {
                        /**
                         * TODO LIST 901104481948 Determine how to get the signup fee or equivalent value.
                         *
                         * Determine how to get the signup fee or equivalent value.
                         */
                        $signupFee = 0;
                        if ($signupFee > 0) {
                            $result[] = [
                                'name'        => $productName.' - Signup Fee',
                                'description' => 'Signup Fee for product '.$productName,
                                'type'        => 'fee',
                                'value'       => $signupFee,
                                'quantity'    => 1,
                                'units'       => $currency,
                                'attributes'  => [
                                    'collaborators' => $productCollaborators,
                                    'categories'    => $productCategories,
                                    'sku'           => $productSku,
                                ],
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
     *
     * @return array
     */
    protected function getProductCollaborators($productId): array
    {
        try {
            return Arr::pluck($this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'nc_product'],
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }

    /**
     * Get product categories.
     *
     * @param $productId
     *
     * @return array
     */
    protected function getProductCategories($productId): array
    {
        $categories = [];

        $productModel   = new ProductModel();
        $categoriesData = $productModel->list_product_categories($productId);
        if ( ! empty($categoriesData)) {
            $categories = array_map(function ($item) {
                return Arr::dot($item, 'category.slug');
            }, $categoriesData);

        }

        return $categories;
    }
}