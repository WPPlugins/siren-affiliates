<?php

namespace Siren\Users\Service\Middleware;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Service\Services\CapabilityService;

/**
 * Constructs {@see RequiresCapabilityMiddleware} for a specific capability.
 *
 * A controller belonging to a gated feature injects this factory and calls
 * `forCapability()` from its `getMiddleware()`, keeping the shared plumbing
 * (user resolver, capability service) in one place so the controller only
 * names the capability it requires.
 *
 * @see \Siren\Users\Service\Middleware\RequiresCapabilityMiddleware
 */
class RequiresCapabilityMiddlewareFactory
{
    protected CurrentUserResolverStrategy $userResolver;
    protected CapabilityService $capabilities;
    protected EntitlementTokenProvider $plan;

    public function __construct(
        CurrentUserResolverStrategy $userResolver,
        CapabilityService $capabilities,
        EntitlementTokenProvider $plan
    ) {
        $this->userResolver = $userResolver;
        $this->capabilities = $capabilities;
        $this->plan = $plan;
    }

    /**
     * @param string $capability A granular capability slug (see {@see \Siren\Users\Core\Enums\Capabilities}).
     */
    public function forCapability(string $capability): RequiresCapabilityMiddleware
    {
        return new RequiresCapabilityMiddleware($capability, $this->userResolver, $this->capabilities);
    }

    /**
     * Gates a route on the organization's plan rather than the caller's token,
     * for a route collaborators reach.
     *
     * @param string $capability A granular capability slug.
     */
    public function forOrganization(string $capability): RequiresOrganizationCapabilityMiddleware
    {
        return new RequiresOrganizationCapabilityMiddleware($capability, $this->plan, $this->capabilities);
    }

    /**
     * Gates the strategies a request chooses rather than the whole route.
     *
     * @param callable(\Siren\Vendor\PHPNomad\Http\Interfaces\Request): iterable<object|null> $choices
     *        Resolves the strategies the request chose. Any that implement
     *        {@see \Siren\Users\Core\Interfaces\RequiresCapability} must be granted.
     */
    public function forChoices(callable $choices): RequiresChosenCapabilitiesMiddleware
    {
        return new RequiresChosenCapabilitiesMiddleware($choices, $this->userResolver, $this->capabilities);
    }

    /**
     * The gate for a plan-only field on a route every plan may otherwise use.
     *
     * A shared write route (saving a program, say) stays open to every plan,
     * but one field on it belongs to a higher plan. The gate applies only when
     * the request actually sets that field to something: an absent field or an
     * empty value changes nothing, so it never costs a lower plan the route.
     *
     * Spread the result at the head of a controller's middleware list.
     *
     * @param Request $request The request being routed.
     * @param string $field The request field that belongs to the capability.
     * @param string $capability A granular capability slug.
     * @return RequiresCapabilityMiddleware[] One gate, or none when the field is unused.
     */
    public function whenFieldFilled(Request $request, string $field, string $capability): array
    {
        if (!$request->hasParam($field)) {
            return [];
        }

        $value = $request->getParam($field);

        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        return [$this->forCapability($capability)];
    }
}
