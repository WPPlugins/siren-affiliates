<?php

namespace Siren\Conversions\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Credits a transaction to a collaborator by hand, as the route that credits
 * a collaborator does for each transaction it is given.
 *
 * The Conversions engine meets it where the engine ships. A build without
 * the engine, such as the Siren Cloud connector, meets it by asking Siren
 * Cloud to do the same. Code outside the engine depends on this contract,
 * never on the engine's classes.
 */
interface ManualAttribution
{
    /**
     * Attributes a transaction to a collaborator, which starts a conversion
     * of the given type for it.
     *
     * @param Transaction $transaction The transaction to credit.
     * @param Collaborator $collaborator The collaborator receiving the credit.
     * @param string $type The conversion type for this attribution.
     * @param int|null $actorId The member who asked for it, or null when no person did.
     */
    public function attributeTransaction(Transaction $transaction, Collaborator $collaborator, string $type, ?int $actorId = null): void;
}
