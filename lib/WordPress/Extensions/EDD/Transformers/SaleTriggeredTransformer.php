<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\SaleTriggered;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\WordPress\Extensions\EDD\Adapters\OrderToTransactionDetailsAdapter;

class SaleTriggeredTransformer
{
    protected OpportunityLocatorService        $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;
    protected MappingDatastore                 $mappings;
    protected LoggerStrategy                   $logger;
    protected EngagementDatastore              $engagements;
    protected ConversionDatastore              $conversions;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;

    public function __construct(
      ConversionDatastore $conversions,
      OrderToTransactionDetailsAdapter $adapter,
      EngagementDatastore $engagements,
      OpportunityLocatorService $opportunityLocator,
      VisitorOpportunity $visitorLocators,
      MappingDatastore $mappings,
      LoggerStrategy $loggerStrategy
    ) {
        $this->detailsAdapter = $adapter;
        $this->engagements = $engagements;
        $this->conversions = $conversions;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappings;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Locate opportunity.
     *
     * @param $orderId
     *
     * @return Opportunity|null
     */
    public function locateOpportunity($orderId) : ?Opportunity
    {
        $order = edd_get_payment($orderId);
        $userId = ($order && $order->user_id) ? $order->user_id : null;

        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }

    /**
     * Check whether order has transaction or not.
     *
     * @param int $orderId
     *
     * @return bool
     */
    protected function orderHasTransaction(int $orderId)
    {
        try {
            $this->mappings->getByExternalId($orderId, 'edd_order', 'transaction');
            return true;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Initialize SaleTriggeredEvent for valid opportunity.
     *
     * @param $orderId
     * @param $orderData
     *
     * @return SaleTriggered|null
     */
    public function getSaleTriggeredEvent($orderId, $orderData) : ?SaleTriggered
    {
        if (! is_int($orderId)) {
            return null;
        }

        $opportunity = $this->locateOpportunity($orderId);

        if (! $opportunity) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        return new SaleTriggered(
          $opportunity->getId(),
          $this->detailsAdapter->toArray($orderId),
          'edd',
          $orderId,
          'edd_order'
        );
    }

}