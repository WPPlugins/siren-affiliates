<?php

namespace Siren\Memberships\Core\Models;

/**
 * An invitation that was just issued or reissued, with whether its email went
 * out. The invite exists either way. The caller needs both facts to tell the
 * admin the truth.
 */
final class IssuedInvite
{
    public function __construct(
        private readonly OrgInvite $invite,
        private readonly bool $emailSent,
    ) {
    }

    public function getInvite(): OrgInvite
    {
        return $this->invite;
    }

    public function emailWasSent(): bool
    {
        return $this->emailSent;
    }
}
