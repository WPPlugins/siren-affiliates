<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Service\Providers\OrgsServiceConfigurationProvider;
use Siren\Organizations\Service\Services\OrgSlugChanger;
use Siren\Users\Core\Interfaces\AuthRateLimiterFactory;

/**
 * What checking and changing the org's slug share: org admins only, an admin's
 * own session (no API key), and a limit per account.
 *
 * Only the caller's own org is ever touched. Another org's id answers 404, as
 * the other org routes do.
 */
abstract class ManagesOrgSlug implements Controller, HasMiddleware
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** Checks and changes one account may make in the window. */
    public const ACCOUNT_LIMIT = 20;
    /** Checks and changes one client address may make in the window. */
    public const ADDRESS_LIMIT = 60;
    /** The window, in seconds. */
    public const WINDOW = 600;

    public function __construct(
        OrgsServiceConfigurationProvider $config,
        protected Response $response,
        protected OrgSlugChanger $slugs,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        protected CurrentUserResolverStrategy $users,
        protected AdminAuthMiddleware $requiresAdmin,
        protected TenantContextProvider $tenantContext,
        protected AuthRateLimiterFactory $rateLimits,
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
            new OrgSlugRateLimit(
                $this->rateLimits->forFailures('org_slug', self::ACCOUNT_LIMIT, self::ADDRESS_LIMIT, self::WINDOW, self::ACCOUNT_LIMIT),
                $this->users
            ),
        ];
    }

    protected function actingUserId(): int
    {
        $user = $this->users->getCurrentUser();

        return $user === null ? 0 : (int) $user->getId();
    }
}
