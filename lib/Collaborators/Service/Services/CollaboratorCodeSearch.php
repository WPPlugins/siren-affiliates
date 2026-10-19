<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;

/**
 * The code half of the collaborator search, `GET /collaborators?s=`.
 *
 * The list route searches names and emails with `LIKE` itself. This adds the
 * collaborators whose codes match the term to the same "any of" group, so a
 * search for a coupon code finds the collaborator who holds it.
 *
 * On a site that reads from Siren Cloud, Cloud's own search matches codes
 * as well, so the Cloud-backed datastores bind a version that adds nothing
 * ({@see \Siren\Collaborators\Remote\Service\Services\CloudCollaboratorCodeSearch}).
 */
class CollaboratorCodeSearch
{
    public function __construct(protected CollaboratorAliasesDatastore $aliases)
    {
    }

    /**
     * Adds an `id IN (...)` clause for collaborators whose codes match the
     * term to the filters' OR group, creating the group when there is none.
     *
     * @param array<int, array<string, mixed>> $filters Filters in the grouped `where()` shape.
     * @return array<int, array<string, mixed>>
     */
    public function addMatches(array $filters, string $searchTerm): array
    {
        try {
            $aliases = $this->aliases->andWhere([
                ['column' => 'code', 'operator' => 'LIKE', 'value' => '%' . $searchTerm . '%']
            ]);

            if (!empty($aliases)) {
                $collaboratorIds = Arr::pluck($aliases, 'collaboratorId');

                // Find or create the OR filter group and add the alias clause
                $orIndex = null;
                foreach ($filters as $index => $filter) {
                    if (($filter['type'] ?? '') === 'OR') {
                        $orIndex = $index;
                        break;
                    }
                }

                if ($orIndex !== null) {
                    $filters[$orIndex]['clauses'][] = [
                        'column' => 'id',
                        'operator' => 'IN',
                        'value' => $collaboratorIds
                    ];
                } else {
                    // Create new OR group with just the alias clause
                    $filters[] = [
                        'type' => 'OR',
                        'clauses' => [
                            ['column' => 'id', 'operator' => 'IN', 'value' => $collaboratorIds]
                        ]
                    ];
                }
            }
        } catch (RecordNotFoundException $e) {
            // No matching aliases, don't modify filters
        }

        return $filters;
    }
}
