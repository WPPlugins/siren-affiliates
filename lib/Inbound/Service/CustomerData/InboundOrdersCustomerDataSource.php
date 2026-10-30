<?php

namespace Siren\Inbound\Service\CustomerData;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Inbound\Core\Datastores\InboundHeldOrder\Interfaces\InboundHeldOrderDatastore;
use Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces\InboundTestDeliveryDatastore;
use Siren\Inbound\Core\Models\InboundHeldOrder;
use Siren\Inbound\Core\Models\InboundTestDelivery;

/**
 * What Siren Cloud keeps about a shopper from a Stripe or Shopify delivery
 * outside the opportunity: an order held for a checkout claim, and a test
 * delivery shown on the connection screen. Both name the store's customer id.
 *
 * Erasure clears the customer id from a held order, which can still be
 * claimed by its checkout, and deletes test deliveries that name the shopper.
 */
class InboundOrdersCustomerDataSource implements CustomerDataSource
{
    public function __construct(
        protected InboundHeldOrderDatastore $heldOrders,
        protected InboundTestDeliveryDatastore $testDeliveries
    ) {
    }

    public static function getId(): string
    {
        return 'inbound-orders';
    }

    public function export(CustomerDataSubject $subject): array
    {
        // A held order and a test delivery hold the store's customer id,
        // which the identifiers in the export already show.
        return [];
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        $removed = 0;

        try {
            foreach (self::storeCustomers($subject) as [$slug, $propertyId, $customerId]) {
                /** @var list<InboundHeldOrder> $held */
                $held = $this->heldOrders->andWhere([
                    ['column' => 'sourceSlug', 'operator' => '=', 'value' => $slug],
                    ['column' => 'customerId', 'operator' => '=', 'value' => $customerId],
                ]);

                foreach ($held as $order) {
                    if ($propertyId !== null && $order->getPropertyId() !== null && $order->getPropertyId() !== $propertyId) {
                        continue;
                    }

                    $this->heldOrders->update($order->getId(), ['customerId' => null]);
                    $removed++;
                }

                /** @var list<InboundTestDelivery> $deliveries */
                $deliveries = $this->testDeliveries->andWhere([
                    ['column' => 'sourceSlug', 'operator' => '=', 'value' => $slug],
                    ['column' => 'customerId', 'operator' => '=', 'value' => $customerId],
                ]);

                foreach ($deliveries as $delivery) {
                    $this->testDeliveries->delete($delivery->getId());
                    $removed++;
                }
            }

            foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
                /** @var list<InboundTestDelivery> $deliveries */
                $deliveries = $this->testDeliveries->andWhere([
                    ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk],
                ]);

                foreach ($deliveries as $delivery) {
                    $this->testDeliveries->delete($delivery->getId());
                    $removed++;
                }
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not clear this customer from held orders and test deliveries. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome($removed);
    }

    /**
     * The store customers the subject names: source slug, Property (null when
     * the identifier names none), and the store's id.
     *
     * @return list<array{0: string, 1: int|null, 2: string}>
     */
    public static function storeCustomers(CustomerDataSubject $subject): array
    {
        $customers = [];

        foreach ($subject->getReferences() as $reference) {
            if (preg_match('/^([a-z0-9_-]+)_customer(?:@property:(\d+))?$/i', $reference->getType(), $match) !== 1) {
                continue;
            }

            $customers[] = [strtolower($match[1]), isset($match[2]) ? (int) $match[2] : null, $reference->getId()];
        }

        return $customers;
    }
}
