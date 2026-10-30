<?php

namespace Siren\Fulfillments\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A collaborator can now earn in a currency the organization pays out
 * automatically, and has not set up the payout method that pays it.
 *
 * It fires when an account becomes active or joins more programs, once per
 * collaborator and payout method, so the collaborator is asked to set up a
 * method once, before any money waits on it.
 *
 * @see \Siren\Notifications\Service\Listeners\AskCollaboratorToSetUpPayouts Raises it.
 */
final class PayoutSetupNeeded implements Event
{
    /**
     * @param int $collaboratorId The collaborator to ask.
     * @param list<string> $methodIds The payout methods they have yet to set up, such as 'stripe'.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly array $methodIds
    ) {
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * @return list<string>
     */
    public function getMethodIds(): array
    {
        return $this->methodIds;
    }

    public static function getId(): string
    {
        return 'payout_setup_needed';
    }
}
