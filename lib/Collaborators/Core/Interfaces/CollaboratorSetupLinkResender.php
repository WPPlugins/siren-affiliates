<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\SetupLinkResend;

/**
 * Emails a fresh setup link to someone who is an active collaborator but has
 * no account to sign in with.
 *
 * A store's move to Siren Cloud brings its collaborators across as active,
 * with no account. Sign-in, forgot-password and the application page turned
 * them away, since each needs an account or the invite email they may never
 * have kept. Those doors call this with the address the person typed.
 *
 * Each platform keeps accounts its own way. Siren Cloud binds one that sends
 * the collaborator invite again, from a task, never inside the request. Where
 * nothing is bound, no address counts, so nothing is sent.
 *
 * Implementations never throw. What the person sees is the caller's choice,
 * and a caller that must not reveal whether the address matched shows the
 * same answer whatever comes back.
 */
interface CollaboratorSetupLinkResender
{
    /**
     * Checks the address now and queues the email when it counts. For a
     * caller that needs the answer, such as the application page.
     *
     * @param string $email The address the person typed.
     * @param int|null $orgId Only a collaborator in this org counts. Null looks in every org.
     */
    public function resend(string $email, ?int $orgId = null): SetupLinkResend;

    /**
     * Queues the check and the email together, so the request does the same
     * work whether or not the address matches. For a caller that must not
     * reveal the answer, such as sign-in and forgot-password.
     *
     * @param string $email The address the person typed.
     */
    public function resendLater(string $email): void;
}
