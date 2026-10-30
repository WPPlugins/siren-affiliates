<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Core\Core\Services\DeletionGuardService;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;
use Siren\Core\Service\Rest\DeletionBlockersController;

/**
 * Says what a collaborator still has attached before anybody deletes it.
 *
 * Endpoint: GET /collaborators/{id}/deletion-blockers
 *
 * @see DeletionBlockersController For the response format.
 * @see DeleteCollaborator For the delete that runs the same check.
 */
class GetCollaboratorDeletionBlockers extends DeletionBlockersController
{
    protected CollaboratorsServiceConfigurationProvider $config;
    protected CollaboratorDatastore $datastore;

    public function __construct(
        Response $response,
        DeletionGuardService $deletionGuard,
        OwnerAccessMiddlewareFactory $ownerAccess,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore $datastore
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
        return Collaborator::class;
    }
}
