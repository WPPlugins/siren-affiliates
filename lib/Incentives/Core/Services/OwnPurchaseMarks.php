<?php

namespace Siren\Incentives\Core\Services;

use Siren\Transactions\Core\Enums\TransactionOrderMappings;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

/**
 * Marks a sale as a collaborator's own purchase
 * (docs/architecture/enrollers-own-purchases.md, section 12).
 *
 * One mapping per sale and collaborator: local type `transaction`, local id
 * the sale, external type `own_purchase`, external id the collaborator. It
 * is written the first time a sale's check finds a candidate who bought
 * it, whatever the rules then do with them, so the portal can tell an own
 * purchase it counted from a referral. It moves with the mappings channel.
 */
class OwnPurchaseMarks
{
    /**
     * The mapping's external type. It sits beside the sale's order mapping,
     * and every reader of the sale's order leaves it out
     * ({@see TransactionOrderMappings}).
     */
    public const MAPPING_TYPE = TransactionOrderMappings::OWN_PURCHASE;

    /** The mapping's local type. */
    public const LOCAL_TYPE = TransactionOrderMappings::LOCAL_TYPE;

    public function __construct(
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Marks the sale as each collaborator's own purchase, once. A failed
     * write is logged and never stops the sale.
     *
     * @param list<int> $collaboratorIds The candidates who bought it.
     */
    public function mark(int $transactionId, array $collaboratorIds): void
    {
        foreach (array_unique($collaboratorIds) as $collaboratorId) {
            try {
                $this->mappings->find($transactionId, self::LOCAL_TYPE, $collaboratorId, self::MAPPING_TYPE);
            } catch (RecordNotFoundException) {
                try {
                    $this->mappings->create([
                        'localId' => $transactionId,
                        'localType' => self::LOCAL_TYPE,
                        'externalId' => $collaboratorId,
                        'externalType' => self::MAPPING_TYPE,
                    ]);
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }
}
