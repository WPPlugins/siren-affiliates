<?php

namespace Siren\Collaborators\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;

/**
 * Ties a collaborator signup form token to the organization that issued it.
 *
 * A signup token is a signed instruction: add this person to these programs
 * with this status. The form that carries it is public, so the token is the
 * only authority on the request. On a platform that hosts many organizations
 * the token must therefore say which one it speaks for, or a token issued by
 * one organization could be replayed against another.
 *
 * A single-organization platform binds the null implementation.
 *
 * @see \Siren\Collaborators\Rest\Service\CreateSignupFormJwt Stamps the claims.
 * @see \Siren\Collaborators\Rest\Service\SubmitCollaboratorRequest Binds the request.
 * @see \Siren\Collaborators\Service\Listeners\HandleCollaboratorSubmission Stamps the confirmation link.
 * @see \Siren\Collaborators\Service\Listeners\ValidateNewCollaborator Stamps the approval link.
 */
interface SignupFormTenantBinding
{
    /**
     * Claims to add to a signup form token when it is issued.
     *
     * The tokens the signup flow mails out later carry the same claims: the
     * applicant's confirmation link and the manager's approval link. Whoever
     * spends one of those links has no session in the org, so the claim is
     * the only thing that can say which org the action belongs to.
     *
     * @return array<string, mixed>
     */
    public function getClaims(): array;

    /**
     * Points the current request at the organization the token was issued
     * for, using the decoded token claims.
     *
     * @param array<string, mixed> $claims
     * @throws RestException When the token names no organization on a platform that needs one.
     */
    public function bind(array $claims): void;
}
