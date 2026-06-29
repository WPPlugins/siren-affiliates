<?php

namespace Siren\Organizations\Service\Strategies;

use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;

/**
 * Org-based implementation of TenantScopingStrategy for multi-tenant platforms (SaaS).
 *
 * Injects orgId from TenantContextProvider into all datastore operations:
 * attributes (create), conditions (where/countWhere), and compound keys (find/update).
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantScopingStrategy
 * @see \Siren\Organizations\Core\Interfaces\TenantContextProvider
 */
class OrgTenantScopingStrategy implements TenantScopingStrategy
{
    protected TenantContextProvider $tenantContext;

    public function __construct(TenantContextProvider $tenantContext)
    {
        $this->tenantContext = $tenantContext;
    }

    /** @inheritDoc */
    public function decorateAttributes(array $attributes): array
    {
        $attributes['orgId'] = $this->tenantContext->getOrgId();

        return $attributes;
    }

    /**
     * @inheritDoc
     *
     * Injects an orgId clause into the given condition groups.
     *
     * Adds the orgId clause to each existing group's clauses rather than
     * prepending a separate group. This preserves groupType relationships
     * (e.g., OR between groups used by getDuplicates) while ensuring every
     * group is tenant-scoped.
     *
     * Skips injection if a group already contains an orgId clause
     * (e.g., from getDuplicates building conditions from a UNIQUE index that includes orgId).
     */
    public function decorateConditions(array $conditions): array
    {
        $orgClause = ['column' => 'orgId', 'operator' => '=', 'value' => $this->tenantContext->getOrgId()];

        if (empty($conditions)) {
            return [
                [
                    'type' => 'AND',
                    'clauses' => [$orgClause]
                ]
            ];
        }

        foreach ($conditions as &$group) {
            if (isset($group['clauses'])) {
                $hasOrgId = false;
                foreach ($group['clauses'] as $clause) {
                    if (isset($clause['column']) && $clause['column'] === 'orgId') {
                        $hasOrgId = true;
                        break;
                    }
                }
                if (!$hasOrgId) {
                    array_unshift($group['clauses'], $orgClause);
                }
            }
        }

        return $conditions;
    }

    /** @inheritDoc */
    public function decorateCompoundKey(array $ids): array
    {
        $ids['orgId'] = $this->tenantContext->getOrgId();

        return $ids;
    }
}
