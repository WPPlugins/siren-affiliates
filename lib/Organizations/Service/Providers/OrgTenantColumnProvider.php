<?php

namespace Siren\Organizations\Service\Providers;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;

/**
 * Org-based implementation of TenantColumnProvider for multi-tenant platforms (SaaS).
 *
 * Provides the orgId column and orgIdIndex for tenant-scoped tables.
 * Tables using this provider will include orgId in their schema.
 *
 * @see \Siren\Organizations\Core\Interfaces\TenantColumnProvider
 */
class OrgTenantColumnProvider implements TenantColumnProvider
{
    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            new Column('orgId', 'INT', [11], 'NOT NULL'),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['orgId'], 'orgIdIndex', 'INDEX'),
        ];
    }

    /**
     * @inheritDoc
     *
     * Prepends 'orgId' to the given fields, scoping indices to the current tenant.
     * For example, scopeIndex(['email']) returns ['orgId', 'email'] for a
     * UNIQUE constraint that ensures one email per org.
     */
    public function scopeIndex(array $fields): array
    {
        return array_merge(['orgId'], $fields);
    }
}
