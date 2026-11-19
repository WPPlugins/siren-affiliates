<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorSetupLinkResender;
use Siren\Collaborators\Core\Models\SetupLinkResend;

/**
 * The resender for a platform that binds none: no address counts, so nothing
 * is sent and every door behaves as it did.
 */
final class NoCollaboratorSetupLinkResender implements CollaboratorSetupLinkResender
{
    public function resend(string $email, ?int $orgId = null): SetupLinkResend
    {
        return SetupLinkResend::notEligible();
    }

    public function resendLater(string $email): void
    {
    }
}
