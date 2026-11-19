<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;

/**
 * Names the collaborator group a program save must hold with
 * CollaboratorGroupSaveLock: the group the program is bound to once the save
 * is done.
 *
 * - When the request sends a non-empty `collaboratorGroupId`, that group.
 * - Otherwise the group the program is bound to now: its
 *   `('program', '<id>', 'collaboratorGroupId')` config row, the row Plus's
 *   BindProgramToCollaboratorGroup writes. A new program has none.
 * - Otherwise null, and the save takes no group lock. An edition without
 *   collaborator groups never writes the row, so it never takes one.
 *
 * It does not ask whether the program pays a cascade. The calculation can
 * change in the same save, and holding a group costs one lock row. A save
 * that moves a program off a group holds only the new one, since losing a
 * dependent can't break a cascade.
 *
 * Read before the program's unit of work starts, under the program's lock,
 * so the stored binding can't change before the save reads it again.
 */
class ProgramBoundGroup
{
    public function __construct(
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param int|null $programId Null for a create.
     * @param array<string, mixed> $params The request's parameters.
     * @throws DatastoreErrorException When the binding can't be read, after logging with the program id.
     */
    public function forSave(?int $programId, array $params): ?int
    {
        $sent = $params['collaboratorGroupId'] ?? null;

        if (is_numeric($sent) && (int) $sent > 0) {
            return (int) $sent;
        }

        if ($programId === null) {
            return null;
        }

        try {
            $stored = $this->configs->getConfigValue('program', (string) $programId, 'collaboratorGroupId', 0);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException(
                $e,
                sprintf('Could not read the collaborator group that program %d is bound to: %s', $programId, $e->getMessage()),
                ['programId' => $programId]
            );

            throw $e;
        }

        return is_numeric($stored) && (int) $stored > 0 ? (int) $stored : null;
    }
}
