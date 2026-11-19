<?php

namespace Siren\Programs\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Service\Services\ProgramStatusGuard;

/**
 * Builds ProgramReadyForLiveMiddleware for one save. The middleware takes the
 * id of the program it checks, which the container can't supply, so the
 * create and update routes take this factory from the container instead and
 * ask it for the middleware once they know the id. A route passes the guard
 * it was built with, so the middleware asks the same guard the route holds.
 */
class ProgramReadyForLiveMiddlewareFactory
{
    public function __construct(
        protected ProgramStatusGuard $guard,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param int|null $programId The program an update saves, or null for a create.
     * @param ProgramStatusGuard|null $guard The guard to ask. The factory's own when null.
     */
    public function forProgram(?int $programId, ?ProgramStatusGuard $guard = null): ProgramReadyForLiveMiddleware
    {
        return new ProgramReadyForLiveMiddleware($guard ?? $this->guard, $this->logger, $programId);
    }
}
