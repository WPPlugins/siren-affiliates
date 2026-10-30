<?php

namespace Siren\WordPress\Extensions\EDD\Adapters;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use EDD\Orders\Order_Adjustment;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Terms\Interfaces\TermProvider;

class OrderToTransactionDetailsAdapter
{
    protected FloatToIntPriceAdapter $priceAdapter;
    /** Resolves the store currency's definition, which the prices are stored through. */
    protected CurrencyProviderService $currencies;
    protected MappingDatastore       $mappings;
    protected LoggerStrategy         $logger;
    protected TermProvider           $termProvider;

    public function __construct(
      FloatToIntPriceAdapter $priceAdapter,
      MappingDatastore $mappings,
      LoggerStrategy $logger,
      TermProvider $termProvider,
        CurrencyProviderService $currencies
    ) {
        $this->mappings = $mappings;
        $this->priceAdapter = $priceAdapter;
        $this->logger = $logger;
        $this->termProvider = $termProvider;
        $this->currencies = $currencies;
    }


    /**
     * Prepare transaction details array.
     *
     * @param int $orderId
     *
     * @return array
     */
    public function toArray(int $orderId) : array
    {
        $order = edd_get_payment($orderId);

        if (! $order) {
            return [];
        }

        $lineItems = edd_get_payment_meta_cart_details($orderId);

        return $this->toArrayFromPayment($order, is_array($lineItems) ? $lineItems : []);
    }

    /**
     * @param \EDD_Payment $order
     * @param array $lineItems Cart details array as returned by edd_get_payment_meta_cart_details.
     */
    public function toArrayFromPayment($order, array $lineItems) : array
    {
        $result = [];
        $currency = edd_get_currency();
        // Prices are stored through the store currency's own definition.
        $definition = $this->currencies->resolveCurrency((string) $currency);

        list($shippingTotal, $signupFee) = $this->calculateFees($order);

        $shippingTotal = $this->priceAdapter->toInt($shippingTotal, $definition);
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

        $signupFee = $this->priceAdapter->toInt($signupFee, $definition);
        if ($signupFee > 0) {
            $result[] = [
              'name'        => 'Signup Fee',
              'description' => 'Signup Fee',
              'type'        => 'fee',
              'value'       => $signupFee,
              'quantity'    => 1,
              'units'       => $currency,
            ];
        }

        /**
         * @var Order_Adjustment $adjustment
         */
        foreach($order->order->adjustments as $adjustment) {
            if ($adjustment->type === 'tax') {
                $result[] = [
                  'name'        => $adjustment->description,
                  'description' => $adjustment->description,
                  'type'        => 'tax',
                  'value'       => $this->priceAdapter->toInt($adjustment->amount, $definition),
                  'quantity'    => 1,
                  'units'       => $currency,
                  'externalId'  => null,
                ];
            }
            else if ($adjustment->type === 'discount') {
                $result[] = [
                  'name'        => $adjustment->description,
                  'description' => $adjustment->description,
                  'type'        => 'discount',
                  'value'       => $this->priceAdapter->toInt($adjustment->amount, $definition) * -1,
                  'quantity'    => 1,
                  'units'       => $currency,
                  'externalId'  => null,
                ];
            }
            else if ($adjustment->type === 'credit') {
                $result[] = [
                  'name'        => $adjustment->description,
                  'description' => $adjustment->description,
                  'type'        => 'discount',
                  'value'       => $this->priceAdapter->toInt($adjustment->amount, $definition) * -1,
                  'quantity'    => 1,
                  'units'       => $currency,
                  'externalId'  => null,
                ];
            }
            else{
                $result[] = [
                  'name'        => $adjustment->description,
                  'description' => $adjustment->description,
                  'type'        => 'fee',
                  'value'       => $this->priceAdapter->toInt($adjustment->amount, $definition),
                  'quantity'    => 1,
                  'units'       => $currency,
                  'externalId'  => null,
                ];
            }
        }

        $itemTaxTotal = 0;

        foreach ($lineItems as $item) {
            // Use pre-discount, pre-tax subtotal. The `price` field from
            // edd_get_payment_meta_cart_details is (subtotal - discount + tax),
            // so using it alongside the separate order-level discount adjustment
            // above would subtract the discount twice.
            $itemSubtotal = $this->priceAdapter->toInt(Arr::get($item, 'subtotal'), $definition);
            $itemQuantity = Arr::get($item, 'quantity', 1);
            $itemId = Arr::get($item, 'id');
            $itemName = Arr::get($item, 'name');
            $itemTaxTotal += $this->priceAdapter->toInt(Arr::get($item, 'tax', 0), $definition);

            $result[] = [
              'name'        => $itemName,
              'externalId'  => $itemId,
              'description' => $itemQuantity.' X '.$item['name'],
              'type'        => 'product',
              'value'       => $itemSubtotal / $itemQuantity,
              'quantity'    => $itemQuantity,
              'units'       => $currency,
              'attributes'  => [
                'collaborators' => $this->getProductCollaborators($itemId),
                'categories'    => $this->termProvider->getSlugs($itemId, 'download_category'),
                'sku'           => get_post_meta($itemId, '_edd_sku', true) ? : null,
              ],
            ];
        }

        // EDD 3.x tax is stored per line item, not as an order-level 'tax'
        // adjustment, so we sum it here. If an order-level 'tax' adjustment
        // was already emitted by the adjustments loop, skip to avoid
        // double-counting.
        $alreadyHasTaxRow = false;
        foreach ($result as $row) {
            if (($row['type'] ?? null) === 'tax') {
                $alreadyHasTaxRow = true;
                break;
            }
        }

        if (!$alreadyHasTaxRow && $itemTaxTotal > 0) {
            $result[] = [
              'name'        => 'Taxes',
              'description' => 'Total taxes',
              'type'        => 'tax',
              'value'       => $itemTaxTotal,
              'quantity'    => 1,
              'units'       => $currency,
              'externalId'  => null,
            ];
        }

        return $result;
    }

    /**
     * Calculate shipping fess, signup fees.
     *
     * @param \EDD_Payment $order
     *
     * @return int[]
     */
    public function calculateFees(\EDD_Payment $order)
    {
        $shippingTotal = $signupFee = 0;
        if (count($order->fees) > 0) {
            foreach ($order->fees as $fee) {
                /**
                 * `simple_shipping` adjustment type key is a part of EDD Simple Shipping plugin.
                 * Reference - https://easydigitaldownloads.com/downloads/simple-shipping/
                 */
                if (false !== strpos($fee['id'], 'simple_shipping')) {
                    $shippingTotal += $fee['amount'];
                } elseif (false !== strpos($fee['id'], 'signup_fee')) {
                    $signupFee += $fee['amount'];
                }
            }
        }

        return [$shippingTotal, $signupFee];
    }

    /**
     * Gets the collaborators for the provided product ID
     *
     * @param $productId
     *
     * @return array
     */
    protected function getProductCollaborators($productId) : array
    {
        try {
            return Arr::pluck($this->mappings->andWhere([
              ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
              ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
              ['column' => 'externalType', 'operator' => '=', 'value' => 'edd_product'],
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return [];
        }
    }
}