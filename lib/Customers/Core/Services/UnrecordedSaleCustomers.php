<?php

namespace Siren\Customers\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

/**
 * The sales whose named customer could not be recorded.
 *
 * Recording a sale's customer never stops the sale
 * ({@see \Siren\Customers\Service\Listeners\RecordSaleCustomer}), so the
 * sale is scored next with no customer on it. The own-purchase check would
 * then read the sale as one that names nobody and keep everyone, the buyer
 * included. The listener marks the sale here instead, and the check reads
 * the mark as a failed read, so the sale rules hold the sale's rewards
 * (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * A renewal is judged by the sale it renews, in a later request, so the
 * mark is stored: one mapping, local type `transaction`, local id the sale,
 * external type {@see MAPPING_TYPE}, external id the sale again. This
 * process also keeps what it marked, so the sale's own scoring needs no read
 * and still sees a mark whose write failed.
 *
 * The sale's own scoring reads this process's marks only
 * ({@see markedHere()}). A renewal's check reads the stored mark of the sale
 * it renews ({@see has()}), only when it found no buyer, so a customer
 * recorded for the sale later, who is then found, voids the mark. The
 * listener that records an earlier sale's customer clears it as well.
 */
class UnrecordedSaleCustomers
{
    /** The mapping's external type. */
    public const MAPPING_TYPE = 'unrecorded_customer';

    /** The mapping's local type. */
    public const LOCAL_TYPE = 'transaction';

    /** @var array<int, true> Transaction ids this process marked, as keys. */
    protected array $transactions = [];

    public function __construct(
        protected ?MappingDatastore $mappings = null,
        protected ?LoggerStrategy $logger = null
    ) {
    }

    /**
     * Notes that the customer the sale named could not be recorded. A
     * failed write is logged, and this process still sees the mark.
     */
    public function mark(int $transactionId): void
    {
        $this->transactions[$transactionId] = true;

        if ($this->mappings === null) {
            return;
        }

        try {
            if (!$this->isStored($transactionId)) {
                $this->mappings->create([
                    'localId' => $transactionId,
                    'localType' => self::LOCAL_TYPE,
                    'externalId' => $transactionId,
                    'externalType' => self::MAPPING_TYPE,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger?->logException($e);
        }
    }

    /**
     * Notes that the sale's customer is recorded, and removes the stored
     * mark.
     *
     * @throws DatastoreErrorException
     */
    public function clear(int $transactionId): void
    {
        unset($this->transactions[$transactionId]);

        if ($this->mappings !== null && $this->isStored($transactionId)) {
            $this->mappings->delete($transactionId, self::LOCAL_TYPE, $transactionId, self::MAPPING_TYPE);
        }
    }

    /**
     * Whether this process marked the sale. Reads nothing, so the sale's own
     * scoring costs no statement more.
     */
    public function markedHere(int $transactionId): bool
    {
        return isset($this->transactions[$transactionId]);
    }

    /**
     * Whether the customer the sale named could not be recorded, in this
     * process or an earlier one.
     *
     * @throws DatastoreErrorException
     */
    public function has(int $transactionId): bool
    {
        if (isset($this->transactions[$transactionId])) {
            return true;
        }

        return $this->mappings !== null && $this->isStored($transactionId);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function isStored(int $transactionId): bool
    {
        if ($this->mappings === null) {
            return false;
        }

        try {
            $this->mappings->find($transactionId, self::LOCAL_TYPE, $transactionId, self::MAPPING_TYPE);

            return true;
        } catch (RecordNotFoundException) {
            return false;
        }
    }
}
