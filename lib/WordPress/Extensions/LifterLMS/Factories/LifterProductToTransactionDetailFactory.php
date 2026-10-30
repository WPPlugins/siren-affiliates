<?php

namespace Siren\WordPress\Extensions\LifterLMS\Factories;


use Siren\Commerce\Interfaces\CurrencyProviderService;
use LLMS_Access_Plan;
use LLMS_Order;
use LLMS_Product;
use LLMS_Transaction;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Terms\Interfaces\TermProvider;


class LifterProductToTransactionDetailFactory
{
    protected FloatToIntPriceAdapter $priceAdapter;
    /** Resolves the store currency's definition, which the prices are stored through. */
    protected ?CurrencyProviderService $currencies;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TermProvider $termProvider;

    public function __construct(FloatToIntPriceAdapter $adapter, MappingDatastore $mappings, LoggerStrategy $logger, TermProvider $termProvider,
        ?CurrencyProviderService $currencies = null)
    {
        $this->logger = $logger;
        $this->mappings = $mappings;
        $this->priceAdapter = $adapter;
        $this->termProvider = $termProvider;
        $this->currencies = $currencies;
    }

    protected function getOrder(int $id): LLMS_Order
    {
        $post = get_post($id);
        if ($post->post_type === 'llms_order') {
            $order = new LLMS_Order($id);
        } else {
            $txn = new LLMS_Transaction($id);
            $order = new LLMS_Order($txn->order_id);
        }

        return $order;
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
                ['column' => 'externalType', 'operator' => '=', 'value' => 'llms_product']
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * @param int $id
     * @return array{description: string, name: string, value: int}
     */
    public function toArray(int $id): array
    {
        $order = $this->getOrder($id);
        $product = new LLMS_Product($order->product_id);
        $accessPlan = new LLMS_Access_Plan($order->plan_id);

        return $this->toArrayFromEntities($order, $product, $accessPlan);
    }

    /**
     * The lines of one payment on an order, valued at what that payment took.
     *
     * A recurring order takes several payments, and a later one can differ
     * from the first, such as when a coupon or a trial priced only the first.
     *
     * @return array{description: string, name: string, value: int}[]
     */
    public function toArrayForTransaction(LLMS_Transaction $transaction): array
    {
        $order = $transaction->get_order();
        $details = $this->toArrayFromEntities(
            $order,
            new LLMS_Product($order->product_id),
            new LLMS_Access_Plan($order->plan_id)
        );

        $details[0]['value'] = $this->priceAdapter->toInt((float) $transaction->get('amount'));

        return $details;
    }

    public function toArrayFromEntities(LLMS_Order $order, LLMS_Product $product, LLMS_Access_Plan $accessPlan): array
    {
        $taxonomy = $product->type === 'llms_membership' ? 'membership_cat' : 'course_cat';
        $type = $product->type === 'llms_membership' ? 'subscription' : 'product';
        $categories = $this->termProvider->getSlugs($product->id, $taxonomy);

        $currency = strtoupper((string) get_lifterlms_currency());

        return [
            [
                'name' => $product->get('title'),
                'description' => 'Paid access to the specified course',
                'externalId' => $product->id,
                'type' => $type,
                // What the order's first payment takes: the trial price when
                // the plan has a trial, so a free trial's sale is worth
                // nothing and its first full charge is a renewal.
                'value' => $this->priceAdapter->toInt(
                    (float) $order->get_initial_price([], 'float'),
                    $this->currencies?->resolveCurrency($currency)
                ),
                'quantity' => 1,
                'units' => $currency,
                'attributes' => [
                    'collaborators' => $this->getProductCollaborators($product->id),
                    'categories' => $categories,
                    'sku' => $accessPlan->sku ? $accessPlan->sku : null,
                ]
            ]
        ];
    }
}