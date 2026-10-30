<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;

/**
 * The links the approved email gives a collaborator on this platform: one to
 * set up their account, and one to sign in.
 *
 * The approved email is shared code, and each platform makes accounts its
 * own way. WordPress offers the setup link only while the site lets people
 * register and the collaborator has no WordPress account. Siren Cloud
 * offers it while no Siren account holds the collaborator, since its
 * registration screen also adds the record to an account the reader already
 * has. Siren Cloud's applied email carries the setup link as well, so an
 * applicant can set up their account before they are approved.
 *
 * @see \Siren\Collaborators\Service\Emails\CollaboratorApprovedEmail
 */
interface CollaboratorAccountLinks
{
    /**
     * The link that sets up the collaborator's account, carrying a token
     * signed now, or null when they should sign in instead.
     */
    public function setupUrl(Collaborator $collaborator): ?string;

    /**
     * The sign-in page, or null when the platform has none to link.
     */
    public function signInUrl(): ?string;
}
