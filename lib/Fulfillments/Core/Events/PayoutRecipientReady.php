<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A collaborator can now receive payouts through a payout method: their
 * Stripe account can take transfers, or they saved a PayPal email.
 *
 * It can fire more than once for the same setup, such as when Stripe sends
 * the same account update twice, so whatever it starts must be safe to start
 * again. Sending the collaborator's waiting payouts is, because each send
 * reads the payout fresh and goes no further once it is processing or paid.
 *
 * @see \Siren\Essentials\Engine\Service\Listeners\SendPayoutsWaitingOnRecipient
 */
final class PayoutRecipientReady implements Event
{
    /**
     * @param int $collaboratorId The collaborator who finished setting up.
     * @param string $methodId The payout method they set up, such as 'stripe' or 'paypal'.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly string $methodId
    ) {
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getMethodId(): string
    {
        return $this->methodId;
    }

    public static function getId(): string
    {
        return 'payout_recipient_ready';
    }
}
