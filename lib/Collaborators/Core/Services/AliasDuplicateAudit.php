<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Models\Alias;

/**
 * Finds the alias rows that stand in the way of one holder per code.
 *
 * A collaborator's code of a type is their newest row of that type. Older
 * rows stay behind as history. A visit through a code is credited to the
 * newest row that holds it. Three kinds of row can stand in the way of the
 * index in a table from before it:
 *
 * - A repeat: one collaborator holds the same code on more than one row,
 *   because they went back to a code they had used before. The older rows
 *   can be deleted without losing anything.
 * - A superseded row: a code a collaborator held in the past, has since
 *   replaced, and that someone else claimed after them. It is neither
 *   anyone's code today nor the row a visit is credited to, so deleting it
 *   changes no credit and no collaborator's code.
 * - A conflict: a code that is today's code of two or more collaborators,
 *   or today's code of one collaborator while a visit through it is
 *   credited to another. Settling it takes a code away from a person,
 *   which is a decision and not a clean-up.
 *
 * Codes are compared without regard to case, as the database compares them.
 *
 * The hosted platform runs its own check in SQL, across organizations.
 * @see \Siren\SaaS\Database\AliasHolderIndexInstaller
 */
class AliasDuplicateAudit
{
    /**
     * @param Alias[] $aliases Every alias row of one organization.
     * @return array{repeats: Alias[], superseded: Alias[], conflicts: array<int, array{type: string, code: string, holders: Alias[]}>}
     *         `repeats` and `superseded` are the rows that can be deleted. Each conflict lists its holders newest first,
     *         so the first is the one credited today.
     */
    public function audit(array $aliases): array
    {
        $groups = [];
        $newestOfHolder = [];

        foreach ($aliases as $alias) {
            $groups[$alias->getType() . '|' . mb_strtolower($alias->getCode())][] = $alias;

            $holder = $alias->getCollaboratorId() . '|' . $alias->getType();

            if (!isset($newestOfHolder[$holder]) || $alias->getIssuedDate() > $newestOfHolder[$holder]) {
                $newestOfHolder[$holder] = $alias->getIssuedDate();
            }
        }

        $repeats = [];
        $superseded = [];
        $conflicts = [];

        foreach ($groups as $rows) {
            // Newest first. Holders who claimed the code in the same second
            // are ordered by collaborator id, lowest first, which is the row
            // the lookup has returned for a tie.
            usort($rows, fn(Alias $a, Alias $b) => [$b->getIssuedDate(), $a->getCollaboratorId()] <=> [$a->getIssuedDate(), $b->getCollaboratorId()]);

            $newestByHolder = [];

            foreach ($rows as $row) {
                if (isset($newestByHolder[$row->getCollaboratorId()])) {
                    $repeats[] = $row;

                    continue;
                }

                $newestByHolder[$row->getCollaboratorId()] = $row;
            }

            $holders = [];

            foreach (array_values($newestByHolder) as $index => $row) {
                // The first row is credited. Any other counts only while it
                // is still its holder's code: their newest row of the type.
                // A row from the same second as their newest counts too,
                // since nothing says which of the two they show.
                $current = $row->getIssuedDate() >= $newestOfHolder[$row->getCollaboratorId() . '|' . $row->getType()];

                if ($index === 0 || $current) {
                    $holders[] = $row;
                } else {
                    $superseded[] = $row;
                }
            }

            if (count($holders) > 1) {
                $conflicts[] = [
                    'type' => $rows[0]->getType(),
                    'code' => $rows[0]->getCode(),
                    'holders' => $holders,
                ];
            }
        }

        return ['repeats' => $repeats, 'superseded' => $superseded, 'conflicts' => $conflicts];
    }
}
