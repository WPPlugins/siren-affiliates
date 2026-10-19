<?php

namespace Siren\Memberships\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Service\Datastores\Membership\MembershipsTable;
use Siren\Memberships\Service\Datastores\OrgInvite\OrgInvitesTable;

/**
 * Rewrites every stored 'member' role to the platform manager value.
 *
 * The role once called member is now platform manager, matching the WordPress
 * edition. Two tables store a role: memberships, and org invites that have not
 * been accepted yet. Both are rewritten, across every org.
 *
 * It runs on every SaaS boot, after the column sync and under the same install
 * lock ({@see \Siren\SaaS\Application::migrate()}). The SaaS has no version
 * gate, so the routine is written to converge: a second run finds no rows and
 * writes nothing. Running on every boot also picks up a row that a container
 * from the previous release wrote during a rolling deploy.
 *
 * Until a row is rewritten, reads still see the new name, because the model
 * adapters pass the stored value through {@see Roles::normalize()}.
 */
class RenameMemberRoleToPlatformManager
{
    /** The value the platform manager role was stored under before the rename. */
    private const OLD_VALUE = 'member';

    public function __construct(
        protected QueryBuilder   $queryBuilder,
        protected ClauseBuilder  $clauseBuilder,
        protected QueryStrategy  $queryStrategy,
        // Migrations work on the raw tables by design. A datastore would scope
        // the query to one org, and this has to reach every org.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected MembershipsTable $memberships,
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected OrgInvitesTable $invites,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return int How many rows were rewritten, across both tables.
     */
    public function up(): int
    {
        $renamed = $this->rename($this->memberships) + $this->rename($this->invites);

        if ($renamed > 0) {
            $this->logger->info(sprintf(
                'Renamed the member role to %s on %d stored rows.',
                Roles::PlatformManager,
                $renamed
            ));
        }

        return $renamed;
    }

    private function rename(Table $table): int
    {
        $renamed = 0;

        foreach ($this->idsHoldingOldValue($table) as $id) {
            try {
                /** @phpstan-ignore phpnomad.database.scope */
                $this->queryStrategy->update($table, ['id' => $id], ['role' => Roles::PlatformManager]);
                $renamed++;
            } catch (\Exception $e) {
                // One bad row must not stop the rest. The adapters still read
                // it as a platform manager, and the next boot tries again.
                $this->logger->logException($e);
            }
        }

        return $renamed;
    }

    /**
     * @return list<int>
     */
    private function idsHoldingOldValue(Table $table): array
    {
        try {
            /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope */
            $where = $this->clauseBuilder
                ->reset()
                ->useTable($table)
                ->where('role', '=', self::OLD_VALUE);

            /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope */
            $query = $this->queryBuilder
                ->reset()
                ->useTable($table)
                ->select('id')
                ->from($table)
                ->where($where);

            /** @phpstan-ignore phpnomad.database.scope */
            $rows = $this->queryStrategy->query($query);
        } catch (RecordNotFoundException $e) {
            // No row holds the old value. This is every boot after the first.
            return [];
        } catch (\Exception $e) {
            // The table may not exist yet on a first install. Nothing to do.
            $this->logger->logException($e);
            return [];
        } finally {
            /** @phpstan-ignore phpnomad.database.scope */
            $this->queryBuilder->reset();
            /** @phpstan-ignore phpnomad.database.scope */
            $this->clauseBuilder->reset();
        }

        $ids = [];

        foreach ($rows as $row) {
            if (isset($row['id'])) {
                $ids[] = (int) $row['id'];
            }
        }

        return $ids;
    }
}
