<?php

namespace Siren\Programs\Service\Rest\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Programs\Core\Models\Builder\ProgramBuilder;

class ProgramFromRequestService
{
    /**
     * Extracts program attributes from the HTTP request and returns them as an array.
     *
     * @param Request $request The HTTP request containing program data parameters.
     * @return array An array of program attributes built from the request parameters.
     * @see ProgramBuilder
     */
    public function getProgramAttributes(Request $request): array
    {
        return (new ProgramBuilder())
            ->setStatus($request->getParam('status'))
            ->setDescription($request->getParam('description'))
            ->setName($request->getParam('name'))
            ->setIncentiveType($request->getParam('incentiveType'))
            ->setIncentiveResolverType($request->getParam('incentiveResolverType'))
            ->setUnits($request->getParam('units'))
            ->build();
    }
}