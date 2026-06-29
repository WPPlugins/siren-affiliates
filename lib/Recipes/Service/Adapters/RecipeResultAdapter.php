<?php

namespace Siren\Recipes\Service\Adapters;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Programs\Core\Models\Program;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

/**
 * Converts recipe apply results from domain objects to API response arrays.
 *
 * Pure conversion only -- no business logic, no side effects.
 *
 * @see \Siren\Recipes\Service\Rest\ApplyRecipe
 */
class RecipeResultAdapter
{
    /**
     * Convert apply results from domain objects to an API response array.
     *
     * Transforms keyed collections of Program, ProgramGroup, Distributor, and
     * Collaborator model objects into indexed arrays of {key, id, name} summaries.
     *
     * @param array{
     *     programs?: array<string, Program>,
     *     programGroups?: array<string, ProgramGroup>,
     *     distributors?: array<string, Distributor>,
     *     collaboratorGroups?: array<string, array{id: int, name: string}>,
     *     collaborators?: array<string, Collaborator>
     * } $results The created entities keyed by recipe key.
     * @return array{programs: list<array{key: string, id: int, name: string}>, programGroups: list<array{key: string, id: int, name: string}>, distributors: list<array{key: string, id: int, name: string}>, collaboratorGroups: list<array{key: string, id: int, name: string}>, collaborators: list<array{key: string, id: int, name: string}>}
     * @see \Siren\Recipes\Core\Events\RecipeApplyRequested::getCreatedPrograms()
     */
    public function toApplyResponse(array $results): array
    {
        return [
            'programs' => $this->summarizeNamed($results['programs'] ?? []),
            'programGroups' => $this->summarizeNamed($results['programGroups'] ?? []),
            'distributors' => $this->summarizeNamed($results['distributors'] ?? []),
            'collaboratorGroups' => $this->summarizeTuples($results['collaboratorGroups'] ?? []),
            'collaborators' => $this->summarizeCollaborators($results['collaborators'] ?? []),
        ];
    }

    /**
     * @param array<string, Program|ProgramGroup|Distributor> $entities
     * @return list<array{key: string, id: int, name: string}>
     */
    private function summarizeNamed(array $entities): array
    {
        $summaries = [];
        foreach ($entities as $key => $entity) {
            $summaries[] = [
                'key' => (string) $key,
                'id' => $entity->getId(),
                'name' => $entity->getName(),
            ];
        }
        return $summaries;
    }

    /**
     * Summarizes pre-flattened {id, name} tuples (used for entity types
     * whose models live outside the base tier, e.g. CollaboratorGroup).
     *
     * @param array<string, array{id: int, name: string}> $tuples
     * @return list<array{key: string, id: int, name: string}>
     */
    private function summarizeTuples(array $tuples): array
    {
        $summaries = [];
        foreach ($tuples as $key => $tuple) {
            $summaries[] = [
                'key' => (string) $key,
                'id' => $tuple['id'],
                'name' => $tuple['name'],
            ];
        }
        return $summaries;
    }

    /**
     * @param array<string, Collaborator> $entities
     * @return list<array{key: string, id: int, name: string}>
     */
    private function summarizeCollaborators(array $entities): array
    {
        $summaries = [];
        foreach ($entities as $key => $entity) {
            $summaries[] = [
                'key' => (string) $key,
                'id' => $entity->getId(),
                'name' => $entity->getFullName() ?? $entity->getEmail() ?? $key,
            ];
        }
        return $summaries;
    }
}
