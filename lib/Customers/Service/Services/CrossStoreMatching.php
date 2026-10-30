<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Service\Services\MergeSuggestionBackfill;

/**
 * An org admin's confirmation that the org's stores are one business whose
 * privacy notices cover linking a shopper across them (decision G4).
 *
 * Until it is given, customers are suggested and merged only within one
 * store. Giving it starts a background pass that finds the matches across
 * stores. Withdrawing it removes the open suggestions across stores. Merges
 * already made stay, and "Split off" undoes them one identity at a time.
 */
class CrossStoreMatching
{
    public function __construct(
        protected ConfigDatastore $configs,
        protected CustomerRecordKind $kind,
        protected MergeSuggestionBackfill $backfill
    ) {
    }

    public function isConfirmed(): bool
    {
        return $this->kind->crossStoreConfirmed();
    }

    /**
     * @throws DatastoreErrorException
     */
    public function confirm(): void
    {
        $this->configs->setConfig(CustomerRecordKind::CROSS_STORE_TYPE, CustomerRecordKind::CROSS_STORE_SUBTYPE, CustomerRecordKind::CROSS_STORE_KEY, '1');
        $this->backfill->start($this->kind);
    }

    /**
     * @throws DatastoreErrorException
     */
    public function withdraw(): void
    {
        $this->configs->setConfig(CustomerRecordKind::CROSS_STORE_TYPE, CustomerRecordKind::CROSS_STORE_SUBTYPE, CustomerRecordKind::CROSS_STORE_KEY, '0');

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
        $this->kind->getSuggestions()->deleteWhere([
            ['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN],
            ['column' => 'matchSignal', 'operator' => '=', 'value' => CustomerRecordKind::SIGNAL_SAME_EMAIL],
        ]);
    }
}
