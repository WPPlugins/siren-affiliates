<?php

namespace Siren\Core\Service\Middlewares;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Services\OwnerScopeService;

/**
 * Owner check for routes whose id parameter IS the collaborator id, such as
 * GET and PUT /collaborators/{id}.
 *
 * Access is granted when the session is org-wide, or when the requested id is
 * the session's own collaborator. Anything else answers 404, the same as an
 * id that does not exist.
 *
 * This is {@see RecordOwnerMiddleware} with the simplest owner resolver. It
 * keeps its own name and constructor because existing controllers build it
 * directly. New code should ask {@see OwnerAccessMiddlewareFactory} instead.
 *
 * @see \Siren\Collaborators\Rest\Service\GetCollaboratorById Example usage
 */
class OwnerBoundAccessMiddleware extends RecordOwnerMiddleware
{
    /**
     * @param CollaboratorDatastore $collaboratorDatastore Datastore for resolving user-to-collaborator mapping
     * @param string $resourceIdParam The request parameter name containing the collaborator id (default: 'id')
     */
    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        string $resourceIdParam = 'id'
    ) {
        parent::__construct(
            new OwnerScopeService($collaboratorDatastore),
            static function (Request $request) use ($resourceIdParam): ?int {
                $id = $request->getParam($resourceIdParam);

                return is_numeric($id) ? (int) $id : null;
            }
        );
    }
}
