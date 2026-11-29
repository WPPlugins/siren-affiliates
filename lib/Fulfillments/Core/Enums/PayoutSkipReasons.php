<?php

namespace Siren\Fulfillments\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Why Siren did not send, or did not create, a payout that is otherwise due.
 *
 * Nothing failed and no payout provider refused anything. Siren held back
 * before it asked a provider for money, and left the payout as it was. A
 * payout the provider refused is `failed` instead, and one that waits for its
 * collaborator to set up where to receive the money carries a
 * {@see PayoutWaitingReasons} reason.
 *
 * @see \Siren\Fulfillments\Core\Services\PayoutSkipRecorder
 */
class PayoutSkipReasons
{
    use Enum;

    /** The organization's owner has not confirmed their email address. */
    public const OwnerEmailUnconfirmed = 'owner_email_unconfirmed';

    /** The collaborator is in the trash or no longer exists. */
    public const CollaboratorGone = 'collaborator_gone';

    /**
     * The collaborator is on their way in and isn't active yet: their email
     * isn't confirmed, they wait for review, or they were invited. What they
     * are owed is paid once they are active.
     */
    public const CollaboratorNotYetActive = 'collaborator_not_yet_active';

    /**
     * The collaborator was turned away before they were ever active. What
     * they earned on their way in is cancelled, and nothing of it is sent.
     */
    public const CollaboratorNeverActive = 'collaborator_never_active';

    /** No automatic payout method is set for the payout's currency. */
    public const NoAutofulfiller = 'no_autofulfiller';

    /** The payout method set for the currency is not registered here. */
    public const MethodUnavailable = 'method_unavailable';

    /** The organization's plan does not include the payout method set for the currency. */
    public const PlanLacksCapability = 'plan_lacks_capability';
}
