<?php

namespace Siren\Obligations\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Obligations\Core\Enums\ObligationSupersessionReasons;

/**
 * One obligation rejected because its sale changed, and the obligation that
 * took its place.
 *
 * An obligation's amount is never changed after the fact. When a sale is
 * partly refunded, each of its rewards that has not been paid is rejected and
 * worked out again, and a new obligation is made for the new amount. This
 * record links the two, so either can be found from the other. A reward that
 * comes to nothing gets no new obligation, and its record says so with no
 * superseding obligation.
 *
 * @see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService
 */
final class ObligationSupersession implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /** The longest change reference the table stores. */
    public const CHANGE_REFERENCE_LENGTH = 191;

    /**
     * @param int $id
     * @param int $supersededObligationId The obligation that was rejected.
     * @param int|null $supersedingObligationId The obligation made in its place, or null when the new reward came to nothing.
     * @param int|null $transactionId The transaction whose change caused it.
     * @param string $reason One of {@see ObligationSupersessionReasons}.
     * @param string|null $changeReference What changed the transaction, such as the refund's id.
     * @param DateTime|null $createdDate When it happened.
     */
    public function __construct(
        int $id,
        private int $supersededObligationId,
        private ?int $supersedingObligationId,
        private ?int $transactionId,
        private string $reason,
        private ?string $changeReference,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getSupersededObligationId(): int
    {
        return $this->supersededObligationId;
    }

    public function getSupersedingObligationId(): ?int
    {
        return $this->supersedingObligationId;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getChangeReference(): ?string
    {
        return $this->changeReference;
    }

    /**
     * Whether a new obligation took the rejected one's place.
     */
    public function wasReplaced(): bool
    {
        return $this->supersedingObligationId !== null;
    }
}
