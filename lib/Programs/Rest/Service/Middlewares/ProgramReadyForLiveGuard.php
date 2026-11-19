<?php

namespace Siren\Programs\Rest\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Programs\Core\Models\ProgramStatusRead;
use Siren\Programs\Service\Services\ProgramStatusGuard;

/**
 * ProgramStatusGuard as the create and update routes ask it, for
 * ProgramSaveService: through ProgramReadyForLiveMiddleware::check() on the
 * route's own request. ProgramSaveService asks it where it asks any guard,
 * inside the locks and before the unit of work opens, and a refusal comes
 * back from save() as the RestException the route answers, with the context
 * and the log line ProgramReadyForLiveMiddleware gives it.
 *
 * It holds no rules and reads nothing itself. The middleware was built for
 * the program the save holds, or for none on a create, and it reads the
 * request's parameters, so the id and the parameters the service passes are
 * the same ones and are not read again.
 */
final class ProgramReadyForLiveGuard extends ProgramStatusGuard
{
    public function __construct(
        private readonly ProgramReadyForLiveMiddleware $ready,
        private readonly Request $request
    ) {
        // The guard's own collaborators are the middleware's to use, so none is set here.
    }

    /**
     * @throws RestException The route's answer to a refusal, from ProgramReadyForLiveMiddleware.
     */
    public function assertCanSave(?int $programId, array $params): ?ProgramStatusRead
    {
        return $this->ready->check($this->request);
    }

    /**
     * Only ProgramBulkAction restores, and it asks the guard itself.
     *
     * @throws \LogicException Always.
     */
    public function restoreTargetFor(int $programId): string
    {
        throw new \LogicException('A route\'s readiness check does not choose a restore status.');
    }
}
