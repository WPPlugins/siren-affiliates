<?php

namespace Siren\Utilities\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastore;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Siren\Utilities\Service\Datastores\Moment\MomentsTable;

/**
 * Keeps the moments Siren has announced in the `moments` table.
 *
 * The first ask for a key records it and answers true. Every later ask
 * answers false. The key is unique per org in the table, so two requests
 * that race to record it cannot both win. The one that loses is told it is
 * not the first.
 *
 * When the table cannot be read or written at all, the moment is announced.
 * A second email is easier to explain than one that never went out, and the
 * email job's own key still stops the same email going twice.
 */
class MomentLedgerService implements MomentLedger
{
    public function __construct(
        protected MomentDatastore $moments,
        protected LoggerStrategy $logger
    ) {
    }

    /** @inheritDoc */
    public function first(string $key): bool
    {
        $key = $this->storedKey($key);

        try {
            if ($this->recorded($key)) {
                return false;
            }

            $this->moments->create(['momentKey' => $key]);

            return true;
        } catch (DatastoreErrorException $e) {
            // Another request recorded it between the read and the insert,
            // or the table is out of reach.
            try {
                if ($this->recorded($key)) {
                    return false;
                }
            } catch (DatastoreErrorException $readFailure) {
                // Out of reach. Announce it.
            }

            $this->logger->logException($e, 'A moment could not be recorded, so it may be announced again.');

            return true;
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function recorded(string $storedKey): bool
    {
        return $this->moments->countAndWhere([
            ['column' => 'momentKey', 'operator' => '=', 'value' => $storedKey],
        ]) > 0;
    }

    /**
     * The key as the column stores it. A key longer than the column is
     * stored as its hash, which names the same moment just as well.
     */
    protected function storedKey(string $key): string
    {
        if (strlen($key) <= MomentsTable::MOMENT_KEY_LENGTH) {
            return $key;
        }

        return 'sha256:' . hash('sha256', $key);
    }
}
