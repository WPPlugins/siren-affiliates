<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Organizations\Core\Exceptions\InvalidOrgSlugException;
use Siren\Organizations\Core\Exceptions\OrgSlugTakenException;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Organizations\Service\Services\OrgSlugChanger;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Users\Core\Interfaces\AuthRateLimiterFactory;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;

/**
 * PUT /orgs/{id}/slug  { slug, confirmSlug }
 *
 * Changes the caller's own org's slug. `confirmSlug` must be the org's current
 * slug, which the admin types to confirm. A slug is only an address in public
 * links, so sessions, API keys and connected sites keep working. Every link
 * already shared stops working at once. Nothing redirects, and the old slug
 * is free for any org to take.
 *
 * A taken slug answers 409 and leaves the org as it was, including when
 * another org took it after a check said it was free. A refused shape or
 * confirmation answers 400. See {@see ManagesOrgSlug} for who may call it.
 */
class ChangeOrgSlug extends ManagesOrgSlug
{
    public function __construct(
        OrgsServiceConfigurationProvider $config,
        Response $response,
        OrgSlugChanger $slugs,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        CurrentUserResolverStrategy $users,
        AdminAuthMiddleware $requiresAdmin,
        TenantContextProvider $tenantContext,
        AuthRateLimiterFactory $rateLimits,
        protected OrgAdapter $adapter,
    ) {
        parent::__construct(
            $config,
            $response,
            $slugs,
            $authPolicyEvaluatorService,
            $currentContextResolverStrategy,
            $users,
            $requiresAdmin,
            $tenantContext,
            $rateLimits
        );
    }

    public function getResponse(Request $request): Response
    {
        // Only the caller's own org. Any other id reads as a missing record,
        // so an admin can neither change nor probe another org.
        if ((int) $request->getParam('id') !== $this->tenantContext->getOrgId()) {
            return $this->response->setError('Organization not found', 404);
        }

        try {
            $org = $this->slugs->change(
                $this->tenantContext->getOrgId(),
                $request->getParam('slug'),
                $request->getParam('confirmSlug'),
                $this->actingUserId()
            );

            return $this->response->setJson($this->adapter->toArray($org))->setStatus(200);
        } catch (InvalidOrgSlugException $e) {
            return $this->response->setError($e->getMessage(), 400);
        } catch (OrgSlugTakenException $e) {
            return $this->response->setError($e->getMessage(), 409);
        } catch (RecordNotFoundException $e) {
            return $this->response->setError('Organization not found', 404);
        } catch (DatastoreErrorException $e) {
            return $this->response->setError('Failed to change the slug', 500);
        }
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}/slug';
    }
}
