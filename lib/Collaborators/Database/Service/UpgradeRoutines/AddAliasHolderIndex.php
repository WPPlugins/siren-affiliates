<?php

namespace Siren\Collaborators\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Services\AliasDuplicateAudit;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases\CollaboratorAliasesTable;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;

/**
 * Adds the one-holder-per-code index to an aliases table that predates it.
 *
 * A new install gets the index from CREATE TABLE. An existing table may hold
 * duplicates, so the routine checks first (see {@see AliasDuplicateAudit}):
 * repeats are removed, and the index is added only when no code is held by
 * two collaborators. When some are, they are logged and the index is left
 * off. The application refuses new duplicates either way.
 *
 * The hosted platform does the same from its installer.
 * @see \Siren\SaaS\Database\AliasHolderIndexInstaller
 */
class AddAliasHolderIndex implements UpgradeRoutine
{
    public function __construct(
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected CollaboratorAliasesTable $table,
        protected CollaboratorAliasesDatastore $aliases,
        protected AliasDuplicateAudit $audit,
        protected UniqueIndexSyncStrategy $indexSync,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.21';
    }

    public function up(): void
    {
        try {
            $result = $this->audit->audit($this->allAliases());

            foreach ($result['repeats'] as $repeat) {
                /** @phpstan-ignore argument.type (deleteWhere interface uses loose array typing; runtime accepts this format) */
                $this->aliases->deleteWhere($this->identityOf($repeat));
            }
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // give it the index from the definition.
            return;
        }

        if ($result['conflicts'] !== []) {
            foreach ($result['conflicts'] as $conflict) {
                $holders = implode(', ', array_map(fn(Alias $alias) => (string) $alias->getCollaboratorId(), $conflict['holders']));

                $this->logger->warning(
                    "The {$conflict['type']} code \"{$conflict['code']}\" is held by collaborators $holders. "
                    . 'The first is credited today. The one-holder-per-code index was not added.'
                );
            }

            return;
        }

        $this->indexSync->addUniqueIndexIfMissing(
            $this->table->getName(),
            CollaboratorAliasesTable::HOLDER_INDEX,
            ['type', 'code']
        );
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
