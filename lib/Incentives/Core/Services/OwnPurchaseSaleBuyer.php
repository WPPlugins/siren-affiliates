<?php

namespace Siren\Incentives\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Interfaces\OwnPurchases;
use Siren\Customers\Core\Models\OwnPurchaseAnswer;
use Siren\Customers\Core\Services\UnrecordedSaleCustomers;
use Siren\Programs\Core\Interfaces\SaleBuyer;

/**
 * The buyer of one sale, as one program's rules, or the distributors that
 * count the sale, ask about it.
 *
 * It reads only when a rule asks, asks {@see OwnPurchases} once for every
 * candidate, and holds that answer, or the failure, for the work that made it: one
 * program's rules, or one award's distributors. Whether the buyer is any
 * collaborator at all is read once more, only when a rule asks it, from the
 * accounts the first read found. A new one is made each
 * time, so nothing it read outlives the work that asked. When it finds a
 * candidate who bought the sale, it marks the sale, and a renewal being
 * judged, as their own purchase ({@see OwnPurchaseMarks}).
 *
 * A renewal's buyer is the buyer of the sale it renews, judged in a later
 * request. When the read finds no buyer there, it also reads whether that
 * sale's customer could not be recorded ({@see UnrecordedSaleCustomers}),
 * and if so it throws, so the renewal is held like a failed read.
 */
final class OwnPurchaseSaleBuyer implements SaleBuyer
{
    /** @var array<int, true>|null The candidates who bought the sale, once read. */
    private ?array $buyers = null;

    /** What the read found, once read. */
    private ?OwnPurchaseAnswer $answer = null;

    /** Why the read failed, once it did, so asking again reads nothing more. */
    private ?DatastoreErrorException $failure = null;

    /** Whether any collaborator holds the buyer's account, once read. */
    private ?bool $aCollaborator = null;

    /** Why that read failed, once it did. */
    private ?DatastoreErrorException $collaboratorFailure = null;

    /**
     * @param list<int> $candidates Every collaborator the program could credit on the sale.
     */
    public function __construct(
        private readonly OwnPurchases $ownPurchases,
        private readonly int $opportunityId,
        private readonly ?int $transactionId,
        private readonly array $candidates,
        private readonly ?OwnPurchaseMarks $marks = null,
        private readonly ?UnrecordedSaleCustomers $unrecordedForRenewal = null,
        private readonly ?int $renewalId = null
    ) {
    }

    /**
     * Reads who bought the sale, when nothing asked yet, and marks it. For
     * a program with no rule on, which asks nothing but still marks an own
     * purchase.
     *
     * @throws DatastoreErrorException
     */
    public function read(): void
    {
        foreach ($this->candidates as $candidate) {
            $this->is($candidate);

            return;
        }
    }

    /** @inheritDoc */
    public function is(int $collaboratorId): bool
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        if ($this->buyers === null) {
            try {
                $answer = $this->ownPurchases->answer($this->opportunityId, $this->transactionId, $this->candidates);
                $buyers = $answer->getBuyers();

                if ($buyers === [] && $this->transactionId !== null && $this->unrecordedForRenewal?->has($this->transactionId)) {
                    throw new DatastoreErrorException('The customer the renewed sale named could not be recorded, so who bought it is unknown.');
                }
            } catch (DatastoreErrorException $e) {
                $this->failure = $e;

                throw $e;
            }

            $this->answer = $answer;
            $this->buyers = array_fill_keys($buyers, true);

            // The first check that finds the buyer marks the sale, and the
            // renewal being judged, whatever the rules then do with them.
            if ($buyers !== [] && $this->transactionId !== null) {
                $this->marks?->mark($this->transactionId, $buyers);
            }

            if ($buyers !== [] && $this->renewalId !== null) {
                $this->marks?->mark($this->renewalId, $buyers);
            }
        }

        return isset($this->buyers[$collaboratorId]);
    }

    /**
     * {@inheritDoc}
     *
     * Read from the store accounts the buyer read found, in one more read,
     * the first time a rule asks. A failure is held like the buyer read's.
     */
    public function isACollaborator(): bool
    {
        if ($this->collaboratorFailure !== null) {
            throw $this->collaboratorFailure;
        }

        if ($this->aCollaborator === null) {
            $this->read();

            try {
                $this->aCollaborator = $this->answer !== null && $this->ownPurchases->isHeldByACollaborator($this->answer);
            } catch (DatastoreErrorException $e) {
                $this->collaboratorFailure = $e;

                throw $e;
            }
        }

        return $this->aCollaborator;
    }
}
