<?php

namespace Siren\Users\Service\Middleware;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Core\Exceptions\CodedAuthorizationException;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Users\Core\Interfaces\HasCapabilities;
use Siren\Users\Service\Services\CapabilityService;

/**
 * Denies a request when the current session lacks a required capability.
 *
 * Placed after the authentication middleware on a route that belongs to a
 * gated feature (e.g. a Plus-only endpoint). It resolves the current user and,
 * if the user carries a capability set ({@see HasCapabilities}), checks it
 * through {@see CapabilityService}. A session with no capability truth (null
 * tokens — no authoritative entitlement authority) is unrestricted and passes,
 * so dev, tests, and unconfigured environments are unaffected; a user with no
 * capability concept at all — the WordPress single-tenant user, which is not a
 * HasCapabilities — is likewise never gated, so this is safe in every platform.
 *
 * Enforcement is opt-in per route by design: only routes that add this
 * middleware are gated, so it can never over-block the many routes that don't.
 *
 * @see \Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory
 * @see \Siren\Users\Service\Services\CapabilityService
 */
class RequiresCapabilityMiddleware implements Middleware
{
    protected string $capability;
    protected CurrentUserResolverStrategy $userResolver;
    protected CapabilityService $capabilities;

    public function __construct(
        string $capability,
        CurrentUserResolverStrategy $userResolver,
        CapabilityService $capabilities
    ) {
        $this->capability = $capability;
        $this->userResolver = $userResolver;
        $this->capabilities = $capabilities;
    }

    /**
     * @inheritDoc
     * @throws AuthorizationException When the session is authoritative and the
     *                                capability is not granted.
     */
    public function process(Request $request): void
    {
        $user = $this->userResolver->getCurrentUser();

        if (!$user instanceof HasCapabilities) {
            return;
        }

        if (!$this->capabilities->grants($user->getEntitlements(), $this->capability)) {
            throw $this->planRequired();
        }
    }

    /**
     * The 403 for a session whose plan lacks the capability. It names the
     * capability and the lowest plan that includes it.
     */
    protected function planRequired(): CodedAuthorizationException
    {
        return new CodedAuthorizationException(
            'Your plan does not include this feature.',
            ApiErrorCode::PLAN_REQUIRED,
            ['capability' => $this->capability, 'plan' => $this->capabilities->minimumTierFor($this->capability)],
            403
        );
    }
}
