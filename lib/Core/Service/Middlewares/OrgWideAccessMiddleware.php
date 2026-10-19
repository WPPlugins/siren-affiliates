<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Service\Services\OwnerScopeService;

/**
 * Refuses owner-bound sessions outright.
 *
 * For routes that act on many records at once (bulk actions) or on the org
 * itself, where a model grant is not enough and there is no single owner to
 * compare against. Collaborators hold Update on the Collaborator model so
 * they can edit their own profile. Without this gate that same grant opens
 * the bulk endpoint, which changes status and program membership for any id.
 *
 * @see OwnerAccessMiddlewareFactory::orgWideOnly()
 */
class OrgWideAccessMiddleware implements Middleware
{
    protected OwnerScopeService $ownerScope;

    public function __construct(OwnerScopeService $ownerScope)
    {
        $this->ownerScope = $ownerScope;
    }

    /**
     * @inheritDoc
     * @throws AuthorizationException When there is no session or the session is owner-bound.
     */
    public function process(Request $request): void
    {
        $user = $request->getUser();

        if (!$user || !$this->ownerScope->isOrgWide($user)) {
            throw new AuthorizationException("You don't have permission to do that.");
        }
    }
}
