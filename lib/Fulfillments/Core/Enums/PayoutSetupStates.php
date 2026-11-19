<?php

namespace Siren\Fulfillments\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Whether a collaborator can be paid automatically in one org.
 *
 * Four states, not a yes or no. An org that pays through no method a
 * collaborator sets up has nothing for them to set up, and an answer that
 * could not be read must never be reported as "not set up".
 *
 * @see \Siren\Fulfillments\Core\Models\PayoutSetup::state()
 */
class PayoutSetupStates
{
    use Enum;

    /** The collaborator has a destination for a method the org can pay through. */
    public const Connected = 'connected';

    /** The org can pay through at least one method, and the collaborator has set up none of them. */
    public const NeedsSetup = 'needs_setup';

    /**
     * The org can pay through no method a collaborator sets up: its plan
     * includes none, or it has connected none. The org pays outside Siren.
     */
    public const NotOffered = 'not_offered';

    /** The plan, or a destination that decides the answer, could not be read. */
    public const Unknown = 'unknown';
}
