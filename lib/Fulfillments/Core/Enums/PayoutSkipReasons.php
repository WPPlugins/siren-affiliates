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

    /** No automatic payout method is set for the payout's currency. */
    public const NoAutofulfiller = 'no_autofulfiller';

    /** The payout method set for the currency is not registered here. */
    public const MethodUnavailable = 'method_unavailable';

    /** The organization's plan does not include the payout method set for the currency. */
    public const PlanLacksCapability = 'plan_lacks_capability';
}
