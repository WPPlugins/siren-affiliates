<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Memberships\Service\Services\MembershipPropertyService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Properties\Core\Events\MemberPropertyAccessGranted;
use Siren\Properties\Core\Events\MemberPropertyAccessRemoved;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;
use Siren\Users\Service\Providers\AuthServiceConfigurationProvider;

/**
 * Sets which properties a member may access within the admin's org (replaces
 * the grant set).
 *
 * PUT /auth/members/{userId}/properties  { propertyIds: number[] }
 *
 * An empty array clears the restriction (restores org-wide access). Every id is
 * validated to belong to the current org. The membership is resolved by
 * (userId, org), so an admin can only ever regrant their own org's members.
 * Admin-only — this is the property-level authorization boundary.
 *
 * Each Property the member gains or loses is announced after the write
 * ({@see MemberPropertyAccessGranted}, {@see MemberPropertyAccessRemoved}).
 * The change is worked out from the Properties the member could reach before
 * and after, since an empty set reaches every Property. Limiting an
 * unrestricted member to one Property removes all the others.
 */
class SetMemberProperties implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;

    protected Response $response;
    protected MembershipDatastore $memberships;
    protected MembershipPropertyService $grants;
    protected PropertyService $properties;
    protected TenantContextProvider $tenantContext;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected ?EventStrategy $events;

    public function __construct(
        Response                         $response,
        AuthServiceConfigurationProvider $config,
        MembershipDatastore              $memberships,
        MembershipPropertyService        $grants,
        PropertyService                  $properties,
        TenantContextProvider            $tenantContext,
        LoggerStrategy                   $logger,
        SessionAuthMiddleware            $jwtAuth,
        AdminAuthMiddleware              $requiresAdmin,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor,
        ?EventStrategy                   $events = null
    ) {
        $this->events = $events;
        $this->endpointBaseConfigProvider = $config;
        $this->response = $response;
        $this->memberships = $memberships;
        $this->grants = $grants;
        $this->properties = $properties;
        $this->tenantContext = $tenantContext;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->requiresAdmin = $requiresAdmin;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->jwtAuth, $this->requiresAdmin];
    }

    public function getResponse(Request $request): Response
    {
        $userId = (int) $request->getParam('userId');
        $raw = $request->getParam('propertyIds');

        if (!is_array($raw)) {
            $this->response->setError('propertyIds must be an array.', 400);
            return $this->response;
        }

        $propertyIds = [];
        foreach ($raw as $value) {
            if (!is_numeric($value) || (int) $value <= 0) {
                $this->response->setError('Each propertyId must be a positive integer.', 400);
                return $this->response;
            }
            $propertyIds[] = (int) $value;
        }

        try {
            $membership = $this->memberships->getByUserAndOrg($userId, $this->tenantContext->getOrgId());
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No such member in this organization.', 404);
            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
            return $this->response;
        }

        try {
            foreach (array_unique($propertyIds) as $propertyId) {
                if (!$this->properties->belongsToCurrentOrg($propertyId)) {
                    $this->response->setError('One or more properties do not belong to this organization.', 400);
                    return $this->response;
                }
            }

            $before = $this->events === null ? null : $this->reachable($this->grants->accessibleFor($membership->getId()));
            $this->grants->setFor($membership->getId(), $propertyIds);
            $accessible = $this->grants->accessibleFor($membership->getId());

            if ($before !== null) {
                $this->announce($membership->getUserId(), $before, $this->reachable($accessible));
            }

            $this->response->setJson([
                'propertyIds' => $accessible,
            ])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        }

        return $this->response;
    }

    /**
     * The Properties of the org a grant set reaches. No grants reach them all.
     *
     * @param int[]|null $accessible
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function reachable(?array $accessible): array
    {
        $all = array_map(static fn($property): int => $property->getId(), $this->properties->all());

        return $accessible === null ? $all : array_values(array_intersect($all, $accessible));
    }

    /**
     * @param int[] $before
     * @param int[] $after
     */
    protected function announce(int $userId, array $before, array $after): void
    {
        foreach (array_diff($after, $before) as $propertyId) {
            $this->events?->broadcast(new MemberPropertyAccessGranted($userId, $propertyId));
        }

        foreach (array_diff($before, $after) as $propertyId) {
            $this->events?->broadcast(new MemberPropertyAccessRemoved($userId, $propertyId));
        }
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    protected function getEndpointTail(): string
    {
        return '/members/{userId}/properties';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
