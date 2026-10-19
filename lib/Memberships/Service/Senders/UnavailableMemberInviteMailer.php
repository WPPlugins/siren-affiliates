<?php

namespace Siren\Memberships\Service\Senders;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Memberships\Core\Events\MemberInvited;
use Siren\Memberships\Core\Interfaces\MemberInviteMailer;

/**
 * The mailer for a platform that has wired up none. It sends nothing, says so
 * in the log, and answers honestly, so the admin is told the email did not go
 * out.
 */
class UnavailableMemberInviteMailer implements MemberInviteMailer
{
    public function __construct(protected LoggerStrategy $logger)
    {
    }

    public function send(MemberInvited $invite): bool
    {
        $this->logger->warning('[member-invite] Invite email not sent: this platform has no invite mailer.', [
            'orgId' => $invite->getOrgId(),
        ]);

        return false;
    }
}
