<?php

namespace Siren\WordPress\Extensions\LearnDash\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromMappingTable;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashCourseToTransactionDetailFactory;

/**
 * Transforms a LearnDash transaction into a Siren SaleTriggered event.
 *
 * Cookie-first attribution ensures the most recently clicked affiliate link
 * gets credit, falling back to the user's mapped opportunity when no cookie exists.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Services\TransactionTransformerService
 */
class TransactionTransformerService
{
    protected OpportunityDatastore $opportunityDatastore;
    protected OpportunityLocatorService $opportunityLocator;
    protected LearnDashCourseToTransactionDetailFactory $transactionDetailFactory;
    protected LoggerStrategy $logger;
    protected MappingDatastore $mappings;
    protected EventStrategy $event;

    public function __construct(
        OpportunityDatastore                    $datastore,
        OpportunityLocatorService               $opportunityLocator,
        LearnDashCourseToTransactionDetailFactory $transactionDetailFactory,
        MappingDatastore                        $mappings,
        EventStrategy                           $event,
        LoggerStrategy                          $logger
    ) {
        $this->event = $event;
        $this->mappings = $mappings;
        $this->logger = $logger;
        $this->opportunityDatastore = $datastore;
        $this->opportunityLocator = $opportunityLocator;
        $this->transactionDetailFactory = $transactionDetailFactory;
    }

    /**
     * Locates the opportunity associated with this transaction.
     *
     * Checks the browser cookie first (most recent affiliate click wins),
     * then falls back to the user-to-opportunity mapping table.
     *
     * @param int $transactionId
     * @return Opportunity|null
     */
    public function locateOpportunity(int $transactionId): ?Opportunity
    {
        $locators = [];

        // Cookie-first: ensures the most recently clicked referral link gets credit.
        if (!is_admin()) {
            $locators = [OpportunityFromCookie::getId()];
        }

        $userId = $this->transactionDetailFactory->getUserId($transactionId);

        if ($userId > 0) {
            $locators[] = [
                'locator' => OpportunityFromMappingTable::getId(),
                'transformer' => fn(OpportunityFromMappingTable $instance) => $instance
                    ->setExternalId($userId)
                    ->setExternalType('user'),
            ];
        }

        return $this->opportunityLocator->locateUsing(...$locators);
    }

    /**
     * Checks whether the given transaction already has a Siren transaction mapping.
     *
     * @param int $transactionId
     * @return bool
     */
    protected function transactionHasMapping(int $transactionId): bool
    {
        try {
            $this->mappings->getByExternalId($transactionId, 'ld_transaction', 'transaction');
            return true;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Creates a SaleTriggered event from the LearnDash transaction.
     *
     * @param int $transactionId The LearnDash transaction post ID.
     * @return SaleTriggered|null Returns null if no opportunity can be located or the transaction is already mapped.
     */
    public function getSaleTriggeredEvent(int $transactionId): ?SaleTriggered
    {
        $opportunity = $this->locateOpportunity($transactionId);

        if (!$opportunity) {
            return null;
        }

        // Prevent duplicate processing if the transaction was already handled.
        if ($this->transactionHasMapping($transactionId)) {
            return null;
        }

        return new SaleTriggered(
            $opportunity->getId(),
            $this->transactionDetailFactory->toArray($transactionId),
            'ld',
            $transactionId,
            'ld_transaction'
        );
    }
}
