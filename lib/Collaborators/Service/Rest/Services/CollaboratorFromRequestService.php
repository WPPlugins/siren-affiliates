<?php

namespace Siren\Collaborators\Service\Rest\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;

class CollaboratorFromRequestService
{
    /**
     * Extracts and builds collaborator attributes from HTTP request parameters.
     *
     * @param Request $request The HTTP request containing collaborator data (email, fullName, nickname, status).
     * @return array The collaborator attributes array built from the request parameters.
     */
    public function getCollaboratorAttributes(Request $request): array
    {
        return (new CollaboratorBuilder())
            ->setEmail($request->getParam('email'))
            ->setFullName($request->getParam('fullName'))
            ->setNickname($request->getParam('nickname'))
            ->setStatus($request->getParam('status'))
            ->build();
    }
}