<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Models\Alias;

/**
 * Finds the alias rows that stand in the way of one holder per code.
 *
 * Two kinds of duplicate can exist in a table from before the unique index:
 *
 * - A repeat: one collaborator holds the same code on more than one row,
 *   because they went back to a code they had used before. The older rows
 *   can be deleted without losing anything.
 * - A conflict: two or more collaborators hold the same code. A visit
 *   through that code is credited to whoever claimed it last, so the others
 *   are showing a code that pays somebody else. Settling it takes a code
 *   away from a person, which is a decision and not a clean-up.
 *
 * Codes are compared without regard to case, as the database compares them.
 *
 * The hosted platform runs the same check in SQL, across organizations.
 * @see \Siren\SaaS\Database\AliasHolderIndexInstaller
 */
class AliasDuplicateAudit
{
    /**
     * @param Alias[] $aliases Every alias row of one organization.
     * @return array{repeats: Alias[], conflicts: array<int, array{type: string, code: string, holders: Alias[]}>}
     *         `repeats` are the rows that can be deleted. Each conflict lists its holders newest first.
     */
    public function audit(array $aliases): array
    {
        $groups = [];

        foreach ($aliases as $alias) {
            $groups[$alias->getType() . '|' . mb_strtolower($alias->getCode())][] = $alias;
        }

        $repeats = [];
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

            if (count($newestByHolder) > 1) {
                $conflicts[] = [
                    'type' => $rows[0]->getType(),
                    'code' => $rows[0]->getCode(),
                    'holders' => array_values($newestByHolder),
                ];
            }
        }

        return ['repeats' => $repeats, 'conflicts' => $conflicts];
    }
}
