<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Conversions\Core\Datastores\Conversion\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\EngagementDatastore;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;
use Siren\WordPress\Extensions\NorthCommerce\Adapters\OrderToTransactionDetailsAdapter;

class SaleTriggeredTransformer
{
    protected ConversionDatastore $conversions;
    protected OrderToTransactionDetailsAdapter $detailsAdapter;
    protected EngagementDatastore $engagements;
    protected OpportunityLocatorService $opportunityLocator;
    protected VisitorOpportunity $visitorLocators;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;

    public function __construct(
        ConversionDatastore $conversions,
        OrderToTransactionDetailsAdapter $detailsAdapter,
        EngagementDatastore $engagements,
        OpportunityLocatorService $opportunityLocator,
        VisitorOpportunity $visitorLocators,
        MappingDatastore $mappings,
        LoggerStrategy $logger
    ) {
        $this->conversions     = $conversions;
        $this->detailsAdapter  = $detailsAdapter;
        $this->engagements     = $engagements;
        $this->opportunityLocator = $opportunityLocator;
        $this->visitorLocators = $visitorLocators;
        $this->mappings        = $mappings;
        $this->logger          = $logger;
    }

    /**
     * Locates an opportunity for the given user by delegating to the opportunity locator service.
     *
     * @param string $userId The unique identifier of the user.
     * @return Opportunity|null Returns the located opportunity, or null if no opportunity is found.
     * @see OpportunityLocatorService
     */
    public function locateOpportunity(string $userId): ?Opportunity
    {
        return $this->opportunityLocator->locateUsing(...$this->visitorLocators->build($userId));
    }

    protected function orderHasTransaction(string $orderId)
    {
        try {
            $this->mappings->getByExternalId($orderId, 'nc_order', 'transaction');

            return true;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Transforms NorthCommerce database row data into a SaleTriggered event.
     *
     * Validates that the order has an associated opportunity and has not already been processed. If valid, creates a new SaleTriggered event with the order details.
     *
     * @param mixed $event The event identifier.
     * @param string $table The database table name.
     * @param array $old The old row data.
     * @param array $new The new row data.
     * @param array $processed The processed row data containing order and customer information.
     * @return SaleTriggered|null Returns a SaleTriggered event if the order is valid and hasn't been processed, or null otherwise.
     * @see SaleTriggered
     */
    public function getSaleTriggeredEvent($event, $table, $old, $new, $processed): ?SaleTriggered
    {
        $orderId    = Arr::get($processed, 'id');
        $customerId = Arr::get($processed, 'customer_id');

        $opportunity = $this->locateOpportunity($customerId);

        if ( ! $opportunity) {
            return null;
        }

        // Don't trigger a sale if the order has already been bound. This means this already happened.
        if ($this->orderHasTransaction($orderId)) {
            return null;
        }

        return new SaleTriggered(
            $opportunity->getId(),
            $this->detailsAdapter->toArray($orderId),
            'nc',
            $orderId,
            'nc_order'
        );
    }
}