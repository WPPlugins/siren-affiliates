<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Finds the opportunity a sale belongs to, including a sale recorded before
 * sales kept their opportunity (before 3.6.266).
 */
class SaleOpportunity
{
    public function __construct(
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements
    ) {
    }

    /**
     * The sale's opportunity: the one it was recorded on, or, for a sale
     * recorded before sales kept one, the opportunity of the engagement its
     * conversion credited. Null when neither is known, or that engagement
     * was deleted.
     *
     * @throws DatastoreErrorException
     */
    public function of(Transaction $transaction): ?int
    {
        if ($transaction->getOpportunityId() !== null) {
            return $transaction->getOpportunityId();
        }

        $conversions = Rows::of($this->conversions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()],
        ], 1, null, 'id', 'ASC'), Conversion::class);

        if ($conversions === []) {
            return null;
        }

        try {
            $engagement = $this->engagements->find($conversions[0]->getEngagementId());
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $engagement instanceof Engagement ? $engagement->getOpportunityId() : null;
    }
}
