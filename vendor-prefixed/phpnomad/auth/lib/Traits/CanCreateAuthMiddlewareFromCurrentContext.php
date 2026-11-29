<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Traits;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Rest\Middleware\AuthorizationMiddleware;

trait CanCreateAuthMiddlewareFromCurrentContext
{
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected AuthPolicyEvaluatorService $authPolicyEvaluatorService;

    /**
     * @param string $action
     * @param string $targetType
     * @return AuthorizationMiddleware
     */
    private function createAuthMiddlewareFromCurrentContext(string $action, string $targetType): AuthorizationMiddleware
    {
        return new AuthorizationMiddleware(
            $this->authPolicyEvaluatorService,
            $this->currentContextResolver->getCurrentContext(),
            new Action($action, $targetType),
        );
    }
}