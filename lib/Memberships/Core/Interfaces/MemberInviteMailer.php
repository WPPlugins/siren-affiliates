<?php

namespace Siren\Memberships\Core\Interfaces;

use Siren\Memberships\Core\Events\MemberInvited;

/**
 * Emails one person their invitation to join an org.
 *
 * The answer says whether the email went out, because the admin who sent the
 * invite is told. The invite used to answer "invited" whether or not anything
 * was mailed, and an admin on a platform with no mail set up waited on an
 * email that was never sent.
 *
 * Implementations never throw. They log why a send failed, with the org id,
 * and answer false.
 *
 * @see \Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender The same contract for collaborator invites.
 */
interface MemberInviteMailer
{
    /**
     * @return bool True when the email was handed to the mail transport.
     */
    public function send(MemberInvited $invite): bool;
}
