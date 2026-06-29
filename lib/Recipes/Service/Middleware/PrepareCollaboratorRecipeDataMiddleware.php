<?php

namespace Siren\Recipes\Service\Middleware;

use DateTime;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
use Siren\Distributions\Core\Models\CollaboratorsDistributors;

/**
 * Bulk-loads the per-collaborator data the export listener nests under each
 * collaborator entry — typed aliases, program bindings, distributor bindings —
 * into in-memory maps keyed by collaboratorId, and stashes them on the request.
 *
 * Without this prep, the export listener would issue 1 + 3N queries (one per
 * collaborator, per nested concern). With it, the listener reads pre-grouped
 * maps in O(1) per collaborator and the request makes exactly four queries
 * total regardless of fleet size.
 *
 * @see \Siren\Collaborators\Service\Listeners\AddCollaboratorsToRecipeExport
 *      consumer of the stashed maps
 */
class PrepareCollaboratorRecipeDataMiddleware implements Middleware
{
    public const ALIASES_PARAM = 'preparedCollaboratorAliases';
    public const PROGRAM_BINDINGS_PARAM = 'preparedCollaboratorProgramBindings';
    public const DISTRIBUTOR_BINDINGS_PARAM = 'preparedCollaboratorDistributorBindings';

    public function __construct(
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorsProgramsDatastore $collaboratorsPrograms,
        protected CollaboratorsDistributorsDatastore $collaboratorsDistributors,
    ) {
    }

    public function process(Request $request): void
    {
        $request->setParam(self::ALIASES_PARAM, $this->groupAliases());
        $request->setParam(self::PROGRAM_BINDINGS_PARAM, $this->groupProgramBindings());
        $request->setParam(self::DISTRIBUTOR_BINDINGS_PARAM, $this->groupDistributorBindings());
    }

    /**
     * @return array<int, list<array{type: string, code: string, issuedDate: string}>>
     */
    protected function groupAliases(): array
    {
        /** @var list<Alias> $records */
        $records = $this->aliases->andWhere([]);

        $map = [];
        foreach ($records as $alias) {
            $map[$alias->getCollaboratorId()][] = [
                'type' => $alias->getType(),
                'code' => $alias->getCode(),
                'issuedDate' => $alias->getIssuedDate()->format(DateTime::ATOM),
            ];
        }

        return $map;
    }

    /**
     * @return array<int, list<array{targetType: string, targetKey: string}>>
     */
    protected function groupProgramBindings(): array
    {
        /** @var list<CollaboratorsPrograms> $records */
        $records = $this->collaboratorsPrograms->andWhere([]);

        $map = [];
        foreach ($records as $link) {
            $map[$link->getCollaboratorId()][] = [
                'targetType' => 'program',
                'targetKey' => 'program_' . $link->getProgramId(),
            ];
        }

        return $map;
    }

    /**
     * @return array<int, list<array{targetType: string, targetKey: string}>>
     */
    protected function groupDistributorBindings(): array
    {
        /** @var list<CollaboratorsDistributors> $records */
        $records = $this->collaboratorsDistributors->andWhere([]);

        $map = [];
        foreach ($records as $link) {
            $map[$link->getCollaboratorId()][] = [
                'targetType' => 'distributor',
                'targetKey' => 'distributor_' . $link->getDistributorId(),
            ];
        }

        return $map;
    }
}
