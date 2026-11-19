<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Exceptions\InvalidOrgNameException;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Adapters\OrgAdapter;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Organizations\Service\Services\OrgRenamer;

/**
 * PUT /orgs/{id}  { name }
 *
 * Renames the caller's own organization. Org admins only: the grant check
 * refuses anyone who can't update an Org (`Org` is in
 * `RoleGrants::ADMIN_ONLY_TARGETS`), and {@see AdminAuthMiddleware} refuses any
 * caller that isn't an admin's own session, an API key among them.
 *
 * The name is trimmed and must be 1 to 100 characters on one line
 * ({@see OrgRenamer::normalize()}). The rename is noted on the org's activity
 * with the old name, the new one and who made it.
 *
 * The slug and the status are not changed here. The slug has its own route,
 * {@see ChangeOrgSlug}, because a change breaks every public application link
 * and `?org=` sign-in link the org has shared and needs a check and a
 * confirmation first. The status is the operator's switch. A request that sends either with a value other than the
 * current one is refused with 400, so a client can't believe it changed one.
 * Sending the current value back, as a client that echoes the record does, is
 * allowed.
 */
class UpdateOrg implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** Fields of the org record no request may change. The message says why. */
    protected const FIXED_FIELDS = [
        'slug' => 'The organization\'s slug is not changed here. Change it from Organization settings, where Siren checks it and asks for a confirmation first.',
        'status' => 'The organization\'s status can\'t be changed here.',
    ];

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        protected Response $response,
        protected OrgDatastore $orgs,
        protected OrgAdapter $adapter,
        protected OrgRenamer $renamer,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        protected CurrentUserResolverStrategy $users,
        protected AdminAuthMiddleware $requiresAdmin,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->endpointBaseConfigProvider = $config;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Org::class),
            $this->requiresAdmin,
        ];
    }

    public function getResponse(Request $request): Response
    {
        $id = (int) $request->getParam('id');

        // Only the caller's own org can be changed here. Any other id is
        // answered as not found, the same way GetOrgById answers it, so an
        // admin of one org can neither edit nor probe another. The auth
        // middleware runs first and sets the session's org.
        if ($id !== $this->tenantContext->getOrgId()) {
            $this->response->setError('Organization not found', 404);
            return $this->response;
        }

        try {
            $current = $this->orgs->find($id);

            if (!$current instanceof Org) {
                throw new DatastoreErrorException('The org record has an unexpected shape.');
            }

            $refusal = $this->fixedFieldRefusal($request, $current);

            if ($refusal !== null) {
                $this->response->setError($refusal, 400);
                return $this->response;
            }

            $org = $this->renamer->rename($id, $request->getParam('name'), $this->actingUserId());
            $this->response->setJson($this->adapter->toArray($org))->setStatus(200);
        } catch (InvalidOrgNameException $e) {
            $this->response->setError($e->getMessage(), 400);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('Organization not found', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Failed to update the organization', 500);
        }

        return $this->response;
    }

    /**
     * Why the request can't be served, when it tries to change a field that
     * stays fixed. Null when it doesn't.
     */
    protected function fixedFieldRefusal(Request $request, Org $current): ?string
    {
        $values = ['slug' => $current->getSlug(), 'status' => $current->getStatus()];

        foreach (self::FIXED_FIELDS as $field => $message) {
            $sent = $request->getParam($field);

            if ($sent !== null && $sent !== $values[$field]) {
                return $message;
            }
        }

        return null;
    }

    /**
     * The user who sent the request. Zero when none is known, which the
     * middleware above never lets through.
     */
    protected function actingUserId(): int
    {
        $user = $this->users->getCurrentUser();

        return $user === null ? 0 : (int) $user->getId();
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}';
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
