<?php

namespace Siren\Collaborators\Rest\Service\Traits;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Middleware\CallbackMiddleware;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;
use Siren\Collaborators\Service\Services\InvalidCollaboratorInvitation;

/**
 * What the public invitation routes share: the token in the body is the
 * only authority, so it is read first, and it decides which organization
 * the request is for. The visitor's own session never does.
 *
 * A link that names an invited record works only while that record is
 * still invited, so a cancelled invitation's link is refused here too
 * ({@see \Siren\Collaborators\Service\Services\InvitedCollaborators::assertCanAccept()}).
 *
 * The using class holds `$tokens` ({@see \Siren\Collaborators\Service\Services\CollaboratorInvitationTokens}),
 * `$tenantBinding` ({@see \Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding})
 * and `$invited` ({@see \Siren\Collaborators\Service\Services\InvitedCollaborators}).
 */
trait ReadsCollaboratorInvitation
{
    /** @var \WeakMap<Request, CollaboratorInvitation> */
    protected \WeakMap $read;

    /**
     * Reads the token and points the request at its organization. A token
     * that can't be used is a 410 with a message for the person.
     */
    protected function readInvitation(): CallbackMiddleware
    {
        return new CallbackMiddleware(function (Request $request): void {
            try {
                $claims = $this->tokens->claims($request->getParam('token'));
                $invitation = $this->tokens->invitation($claims);
            } catch (InvalidCollaboratorInvitation $e) {
                throw new RestException(\esc_html($e->getMessage()), [], 410);
            }

            $this->tenantBinding->bind($claims);

            try {
                $this->invited->assertCanAccept($this->tokens->invitedId($claims), $invitation->email);
            } catch (InvalidCollaboratorInvitation $e) {
                throw new RestException(\esc_html($e->getMessage()), [], 410);
            } catch (DatastoreErrorException $e) {
                throw new RestException('Something went wrong when reading the invitation.', [], 500);
            }

            $this->read[$request] = $invitation;
        });
    }

    protected function invitationOf(Request $request): CollaboratorInvitation
    {
        return $this->read[$request];
    }
}
