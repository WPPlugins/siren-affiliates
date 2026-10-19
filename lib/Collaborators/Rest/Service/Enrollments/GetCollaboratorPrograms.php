<?php

namespace Siren\Collaborators\Rest\Service\Enrollments;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorsProgramsAdapter;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Core\Service\Rest\AdapterListController;

/**
 * GET /collaborator-programs: program enrollments, one row per collaborator
 * and program.
 *
 * Query parameters, each an exact match, and a comma separated list matches
 * any of its values:
 * - collaboratorId
 * - programId
 *
 * `?collaboratorId=4&programId=2,3` answers "which of these programs is this
 * collaborator enrolled in", the check a site makes before awarding a
 * referral or a coupon use.
 */
class GetCollaboratorPrograms extends AdapterListController
{
    public function __construct(
        Response $response,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected CollaboratorsProgramsDatastore $enrollments,
        protected CollaboratorsProgramsAdapter $adapter
    ) {
        parent::__construct($response, $authPolicyEvaluatorService, $currentContextResolver);
    }

    public function getEndpoint(): string
    {
        return '/collaborator-programs';
    }

    protected function getDatastore(): DatastoreHasWhere&DatastoreHasCounts
    {
        return $this->enrollments;
    }

    protected function present(object $record): ?array
    {
        return $record instanceof CollaboratorsPrograms ? $this->adapter->toArray($record) : null;
    }

    protected function getModelClass(): string
    {
        return CollaboratorsPrograms::class;
    }

    protected function getFilterableColumns(): array
    {
        return ['collaboratorId', 'programId'];
    }

    protected function getSortableColumns(): array
    {
        return ['collaboratorId', 'programId'];
    }
}
