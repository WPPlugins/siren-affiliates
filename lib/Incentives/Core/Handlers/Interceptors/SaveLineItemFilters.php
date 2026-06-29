<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Incentives\Core\Traits\WithMetadataHandlerEventValidations;

/**
 * Saves line item filters when a program is created or updated via REST API.
 *
 * Line item filters determine which products/items are included when calculating
 * commissions (by category, SKU, product type, or collaborator ownership).
 *
 * @extends CanHandle<ProgramActionEvent>
 */
class SaveLineItemFilters implements CanHandle
{
    use WithMetadataHandlerEventValidations;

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
     * Handle saving line item filters for a program.
     *
     * @param ProgramActionEvent $event
     * @return void
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $lineItemFilters = $event->getRequest()->getParam('lineItemFilters');
        $programId = $event->getProgramId();
        $type = 'program';

        // If lineItemFilters is not provided, clear all filters
        if ($lineItemFilters === null || !is_array($lineItemFilters)) {
            $this->clearAllFilters($programId, $type);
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
                $this->lineItemTypesDatastore->setLineItemTypes($programId, $type, $normalizedTypes);
            } else {
                $this->lineItemTypesDatastore->deleteLineItemTypes($programId, $type);
            }

            // Handle collaboratorOwned
            $collaboratorOwned = $lineItemFilters['collaboratorOwned'] ?? false;
            if ($collaboratorOwned) {
                $this->ownershipDatastore->setRequiresOwnership($programId, $type, true);
            } else {
                $this->ownershipDatastore->deleteRequiresOwnership($programId, $type);
            }

            // Handle withSkus
            $withSkus = $lineItemFilters['withSkus'] ?? null;
            if (is_array($withSkus) && !empty($withSkus)) {
                $this->skuDatastore->setProductSkus($programId, $type, $withSkus);
            } else {
                $this->skuDatastore->deleteProductSkus($programId, $type);
            }

            // Handle inCategories
            $inCategories = $lineItemFilters['inCategories'] ?? null;
            if (is_array($inCategories) && !empty($inCategories)) {
                // Convert to strings (categories may come as ints from frontend)
                $categories = array_map('strval', $inCategories);
                $this->categoryDatastore->setProductCategories($programId, $type, $categories);
            } else {
                $this->categoryDatastore->deleteProductCategories($programId, $type);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving line item filters", [], 500);
        }
    }

    /**
     * Clear all line item filters for a program.
     */
    protected function clearAllFilters(int $programId, string $type): void
    {
        try {
            $this->lineItemTypesDatastore->deleteLineItemTypes($programId, $type);
            $this->ownershipDatastore->deleteRequiresOwnership($programId, $type);
            $this->skuDatastore->deleteProductSkus($programId, $type);
            $this->categoryDatastore->deleteProductCategories($programId, $type);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            // Don't throw on clear - just log
        }
    }
}
