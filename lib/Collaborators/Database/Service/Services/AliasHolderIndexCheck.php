<?php

namespace Siren\Collaborators\Database\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Services\AliasDuplicateAudit;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases\CollaboratorAliasesTable;
use Siren\Collaborators\Service\Listeners\AddSharedTrackingCodesNotice;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Gives a site's aliases table the one-holder-per-code index once its codes
 * allow it, and keeps the codes that don't for a notice.
 *
 * The check (see {@see AliasDuplicateAudit}) deletes repeats and superseded
 * rows, which changes no credit and no collaborator's code. A code that two
 * collaborators hold today is kept as a finding and the index waits. The
 * check runs again until the index is in place: the flag it leaves tells
 * the admin screens to run it on the next load.
 *
 * The hosted platform does its own check from its installer.
 * @see \Siren\SaaS\Database\AliasHolderIndexInstaller
 */
class AliasHolderIndexCheck
{
    /** Set while the index is missing, so the check runs again. */
    public const PENDING_FLAG = 'tracking-code-index-pending';

    public function __construct(
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected CollaboratorAliasesTable $table,
        protected CollaboratorAliasesDatastore $aliases,
        protected AliasDuplicateAudit $audit,
        protected UniqueIndexSyncStrategy $indexSync,
        protected UpgradeFindings $findings,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return bool Whether the index is in place afterwards.
     */
    public function run(): bool
    {
        try {
            $result = $this->audit->audit($this->allAliases());

            foreach (array_merge($result['repeats'], $result['superseded']) as $row) {
                /** @phpstan-ignore argument.type (deleteWhere interface uses loose array typing; runtime accepts this format) */
                $this->aliases->deleteWhere($this->identityOf($row));
            }
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // give it the index from the definition.
            return false;
        }

        try {
            if ($result['conflicts'] !== []) {
                $this->keepConflicts($result['conflicts']);

                return false;
            }

            $this->indexSync->addUniqueIndexIfMissing(
                $this->table->getName(),
                CollaboratorAliasesTable::HOLDER_INDEX,
                ['type', 'code']
            );

            if (!$this->indexSync->hasIndex($this->table->getName(), CollaboratorAliasesTable::HOLDER_INDEX)) {
                $this->findings->setFlag(self::PENDING_FLAG);

                return false;
            }

            $this->findings->forgetAll(AddSharedTrackingCodesNotice::NOTICE);
            $this->findings->clearFlag(self::PENDING_FLAG);

            return true;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }
    }

    /**
     * Whether the last check left the index missing.
     */
    public function isPending(): bool
    {
        return $this->findings->hasFlag(self::PENDING_FLAG);
    }

    /**
     * @param array<int, array{type: string, code: string, holders: Alias[]}> $conflicts
     * @throws DatastoreErrorException
     */
    protected function keepConflicts(array $conflicts): void
    {
        $kept = [];

        foreach ($conflicts as $conflict) {
            $holders = array_map(fn(Alias $alias) => $alias->getCollaboratorId(), $conflict['holders']);

            $this->logger->warning(
                "The {$conflict['type']} code \"{$conflict['code']}\" is held by collaborators " . implode(', ', $holders) . '. '
                . 'The first is credited today. The one-holder-per-code index was not added.'
            );

            // A code can be as long as a config key, so the key names it by hash.
            $kept[$conflict['type'] . ':' . sha1(mb_strtolower($conflict['code']))] = [
                'type' => $conflict['type'],
                'code' => $conflict['code'],
                'holders' => $holders,
            ];
        }

        $this->findings->replace(AddSharedTrackingCodesNotice::NOTICE, $kept);
        $this->findings->setFlag(self::PENDING_FLAG);
    }

    /**
     * @return Alias[]
     * @throws DatastoreErrorException
     */
    protected function allAliases(): array
    {
        try {
            /** @var Alias[] $aliases */
            $aliases = $this->aliases->andWhere([]);

            return $aliases;
        } catch (RecordNotFoundException $e) {
            return [];
        }
    }

    /**
     * @return array<int, array{column: string, operator: string, value: mixed}>
     */
    protected function identityOf(Alias $alias): array
    {
        return [
            ['column' => 'code', 'operator' => '=', 'value' => $alias->getCode()],
            ['column' => 'type', 'operator' => '=', 'value' => $alias->getType()],
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $alias->getCollaboratorId()],
            ['column' => 'dateIssued', 'operator' => '=', 'value' => $alias->getIssuedDate()->format('Y-m-d H:i:s')],
        ];
    }
}
