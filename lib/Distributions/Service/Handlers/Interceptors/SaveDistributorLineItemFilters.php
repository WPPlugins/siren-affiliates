<?php

namespace Siren\Distributions\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;
use Siren\Distributions\Service\Traits\WithDistributorEventValidations;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;

/**
 * Saves line item filters when a distributor is created or updated via REST API.
 *
 * Line item filters determine which products/items are included when calculating
 * distribution amounts (by category, SKU, product type, or collaborator ownership).
 *
 * @extends CanHandle<DistributorActionEvent>
 */
class SaveDistributorLineItemFilters implements CanHandle
{
    use WithDistributorEventValidations;

    protected TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore;
    protected TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore;
    protected ProgramTransactionDetailProductSkuDatastore $skuDatastore;
    protected TransactionDetailProductCategoryDatastore $categoryDatastore;
    protected LoggerStrategy $logger;

    public function __construct(
        TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore,
        TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore,
        ProgramTransactionDetailProductSkuDatastore $skuDatastore,
        TransactionDetailProductCategoryDatastore $categoryDatastore,
        LoggerStrategy $logger
    ) {
        $this->lineItemTypesDatastore = $lineItemTypesDatastore;
        $this->ownershipDatastore = $ownershipDatastore;
        $this->skuDatastore = $skuDatastore;
        $this->categoryDatastore = $categoryDatastore;
        $this->logger = $logger;
    }

    /**
     * Handle saving line item filters for a distributor.
     *
     * @param DistributorActionEvent $event
     * @return void
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $lineItemFilters = $event->getRequest()->getParam('lineItemFilters');
        $distributorId = $event->getDistributorId();
        $type = 'distribution';

        // If lineItemFilters is not provided, clear all filters
        if ($lineItemFilters === null || !is_array($lineItemFilters)) {
            $this->clearAllFilters($distributorId, $type);
            return;
        }

        try {
            // Handle withTypes (products, subscriptions)
            // Map plural forms from frontend to singular forms used in transaction details
            $typeMapping = [
                'products' => 'product',
                'subscriptions' => 'subscription',
            ];
            $withTypes = $lineItemFilters['withTypes'] ?? null;
            if (is_array($withTypes) && !empty($withTypes)) {
                $normalizedTypes = array_map(fn($t) => $typeMapping[$t] ?? $t, $withTypes);
                $this->lineItemTypesDatastore->setLineItemTypes($distributorId, $type, $normalizedTypes);
            } else {
                $this->lineItemTypesDatastore->deleteLineItemTypes($distributorId, $type);
            }

            // Handle collaboratorOwned
            $collaboratorOwned = $lineItemFilters['collaboratorOwned'] ?? false;
            if ($collaboratorOwned) {
                $this->ownershipDatastore->setRequiresOwnership($distributorId, $type, true);
            } else {
                $this->ownershipDatastore->deleteRequiresOwnership($distributorId, $type);
            }

            // Handle withSkus
            $withSkus = $lineItemFilters['withSkus'] ?? null;
            if (is_array($withSkus) && !empty($withSkus)) {
                $this->skuDatastore->setProductSkus($distributorId, $type, $withSkus);
            } else {
                $this->skuDatastore->deleteProductSkus($distributorId, $type);
            }

            // Handle inCategories
            $inCategories = $lineItemFilters['inCategories'] ?? null;
            if (is_array($inCategories) && !empty($inCategories)) {
                // Convert to strings (categories may come as ints from frontend)
                $categories = array_map('strval', $inCategories);
                $this->categoryDatastore->setProductCategories($distributorId, $type, $categories);
            } else {
                $this->categoryDatastore->deleteProductCategories($distributorId, $type);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving line item filters", [], 500);
        }
    }

    /**
     * Clear all line item filters for a distributor.
     */
    protected function clearAllFilters(int $distributorId, string $type): void
    {
        try {
            $this->lineItemTypesDatastore->deleteLineItemTypes($distributorId, $type);
            $this->ownershipDatastore->deleteRequiresOwnership($distributorId, $type);
            $this->skuDatastore->deleteProductSkus($distributorId, $type);
            $this->categoryDatastore->deleteProductCategories($distributorId, $type);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            // Don't throw on clear - just log
        }
    }
}
