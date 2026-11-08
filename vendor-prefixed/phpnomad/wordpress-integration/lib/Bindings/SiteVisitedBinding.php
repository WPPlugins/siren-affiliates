<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Bindings;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Framework\Events\SiteVisited;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class SiteVisitedBinding
{
    protected CurrentContextResolverStrategy $contextResolver;
    protected CurrentUserResolverStrategy $userResolver;
    private static bool $ran = false;

    public function __construct(CurrentContextResolverStrategy $contextResolver, CurrentUserResolverStrategy $currentUserResolver)
    {
        $this->contextResolver = $contextResolver;
        $this->userResolver = $currentUserResolver;
    }

    public function __invoke(): ?SiteVisited
    {
        // Ensure this binding only runs once per request.
        if(static::$ran){
            return null;
        }

        static::$ran = true;

        $context = $this->contextResolver->getCurrentContext();
        $user    = $this->userResolver->getCurrentUser();

        if (is_admin() || $context !== SessionContexts::Web) {
            return null;
        }

        return new SiteVisited($user ? $user->getId() : null);
    }
}