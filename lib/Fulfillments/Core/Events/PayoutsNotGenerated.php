<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Enums\PayoutSkipReasons;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Approved rewards were left out of payout generation because their
 * collaborator may not be paid now: they are in the trash or no longer exist
 * ({@see PayoutSkipReasons::CollaboratorGone}), or they are on their way in
 * and aren't active yet ({@see PayoutSkipReasons::CollaboratorNotYetActive}).
 *
 * The rewards stay approved and join the next generation once the
 * collaborator is restored or active. It carries only the rewards not noted
 * before for this reason, so a generation that finds the same rewards again
 * raises nothing.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutSkipRecorder Raises it.
 */
final class PayoutsNotGenerated implements Event
{
    /**
     * @param list<Obligation> $obligations
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $obligations,
        public readonly ?PayoutActor $actor = null,
        public readonly string $reason = PayoutSkipReasons::CollaboratorGone
    ) {
    }

    /**
     * Why the rewards were left out, one of {@see PayoutSkipReasons}.
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    public function getActor(): ?PayoutActor
    {
        return $this->actor;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * @return list<Obligation>
     */
    public function getObligations(): array
    {
        return $this->obligations;
    }

    public static function getId(): string
    {
        return 'payouts_not_generated';
    }
}
