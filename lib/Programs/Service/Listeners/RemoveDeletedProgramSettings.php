<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Events\ProgramDeleted;

/**
 * Removes a program's settings rows once the program is permanently deleted.
 *
 * A program keeps its engagement types, post-conversion actions and
 * transaction compilers in their own tables, and its incentive and filter
 * settings as config rows keyed by the program id. Deleting the program used
 * to leave all of them behind. Each step is tried on its own, so one failure
 * does not stop the rest.
 *
 * @implements CanHandle<ProgramDeleted>
 */
class RemoveDeletedProgramSettings implements CanHandle
{
    /**
     * Config types whose subtype is the program id.
     */
    private const PROGRAM_CONFIG_TYPES = ['incentive', 'program'];

    /**
     * Config type whose subtype is the id of an engagement type row.
     */
    private const ENGAGEMENT_TYPE_ARG = 'programEngagementTypeArg';

    protected ProgramEngagementTypeDatastore $engagementTypes;
    protected ProgramPostConversionActionDatastore $postConversionActions;
    protected ProgramTransactionCompilerDatastore $transactionCompilers;
    protected ConfigDatastore $configs;
    protected LoggerStrategy $logger;

    public function __construct(
        ProgramEngagementTypeDatastore $engagementTypes,
        ProgramPostConversionActionDatastore $postConversionActions,
        ProgramTransactionCompilerDatastore $transactionCompilers,
        ConfigDatastore $configs,
        LoggerStrategy $logger
    ) {
        $this->engagementTypes = $engagementTypes;
        $this->postConversionActions = $postConversionActions;
        $this->transactionCompilers = $transactionCompilers;
        $this->configs = $configs;
        $this->logger = $logger;
    }

    /**
     * @param ProgramDeleted $event
     */
    public function handle(Event $event): void
    {
        $programId = $event->getProgramId();
        $byProgram = [['column' => 'programId', 'operator' => '=', 'value' => $programId]];

        // The calculation arguments of an engagement type are config rows
        // keyed by the engagement type row, so read the rows before they go.
        $engagementTypeIds = $this->getRowIds($this->engagementTypes, $byProgram);
        if ($engagementTypeIds !== []) {
            $this->remove($this->configs, [
                ['column' => 'type', 'operator' => '=', 'value' => self::ENGAGEMENT_TYPE_ARG],
                ['column' => 'subtype', 'operator' => 'IN', 'value' => $engagementTypeIds],
            ]);
        }

        $this->remove($this->engagementTypes, $byProgram);
        $this->remove($this->postConversionActions, $byProgram);
        $this->remove($this->transactionCompilers, $byProgram);
        $this->remove($this->configs, [
            ['column' => 'type', 'operator' => 'IN', 'value' => self::PROGRAM_CONFIG_TYPES],
            ['column' => 'subtype', 'operator' => '=', 'value' => (string) $programId],
        ]);
    }

    /**
     * Reads the ids of the rows that match, as strings, because a config
     * subtype is stored as text.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @return string[]
     */
    protected function getRowIds(DatastoreHasWhere $datastore, array $conditions): array
    {
        try {
            /** @var object[] $rows */
            $rows = $datastore->andWhere($conditions);

            $ids = [];
            foreach ($rows as $row) {
                if (method_exists($row, 'getId')) {
                    $ids[] = (string) $row->getId();
                }
            }

            return $ids;
        } catch (DatastoreErrorException $e) {
            if (!$e instanceof RecordNotFoundException) {
                $this->logger->logException($e);
            }

            return [];
        }
    }

    /**
     * Removes the rows that match. Each call stands alone, so one failure
     * does not stop the rest. Nothing to remove is not an error.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     */
    protected function remove(DatastoreHasWhere $datastore, array $conditions): void
    {
        try {
            // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
            $datastore->deleteWhere($conditions);
        } catch (RecordNotFoundException $e) {
            // Nothing to remove.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
