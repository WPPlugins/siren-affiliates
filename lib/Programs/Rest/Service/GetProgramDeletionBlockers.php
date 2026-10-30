<?php

namespace Siren\Programs\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;
use Siren\Core\Service\Rest\DeletionBlockersController;

/**
 * Says what a program still has attached before anybody deletes it.
 *
 * Endpoint: GET /programs/{id}/deletion-blockers
 *
 * @see DeletionBlockersController For the response format.
 * @see DeleteProgram For the delete that runs the same check.
 */
class GetProgramDeletionBlockers extends DeletionBlockersController
{
    protected ProgramsServiceConfigurationProvider $config;
    protected ProgramDatastore $datastore;

    public function __construct(
        Response $response,
        DeletionGuardService $deletionGuard,
        OwnerAccessMiddlewareFactory $ownerAccess,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        ProgramsServiceConfigurationProvider $config,
        ProgramDatastore $datastore
    ) {
        parent::__construct($response, $deletionGuard, $ownerAccess, $authPolicyEvaluatorService, $currentContextResolverStrategy);
        $this->config = $config;
        $this->datastore = $datastore;
    }

    protected function getEndpointBase(): string
    {
        return $this->config->getEndpointBase();
    }

    protected function getDatastore(): Datastore
    {
        return $this->datastore;
    }

    protected function getRecordType(): string
    {
        return Program::class;
    }
}
