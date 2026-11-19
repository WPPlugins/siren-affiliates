<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Core\Interfaces\ProgramNotYetLiveMark;

/**
 * Remembers which programs have never gone live, so the trash can't turn a
 * program that ran back into a draft, and integrations hear of a program
 * only once it can run.
 *
 * The mark is the configs row `(type = 'program', subtype = <program id>,
 * configKey = 'notYetLive')`, holding the date the draft was created. It
 * moves to Siren Cloud with the program's other `program/<id>/*` rows.
 * Programs created before drafts existed hold no mark and so count as live,
 * which is true of them.
 *
 * ProgramStatusWriter is the only caller that writes or removes the mark,
 * always in the same unit of work as the status write it goes with.
 *
 * Every failure logs the program id and the operation at error level, then
 * throws, so a save never reports success over a mark it failed to write.
 */
class ProgramGoLiveRecord implements ProgramNotYetLiveMark
{
    public const CONFIG_KEY = 'notYetLive';

    public function __construct(protected ConfigDatastore $configs, protected LoggerStrategy $logger)
    {
    }

    /**
     * Whether the program holds the `notYetLive` mark.
     *
     * @inheritDoc
     * @throws DatastoreErrorException When the mark can't be read. Never answered as unmarked.
     */
    public function isMarkedNotYetLive(int $programId): bool
    {
        try {
            return $this->configs->getConfigValue('program', (string) $programId, self::CONFIG_KEY) !== null;
        } catch (DatastoreErrorException $e) {
            $this->fail($e, $programId, 'read');
        }
    }

    /**
     * Marks a program created as a draft. ProgramStatusWriter::created() calls
     * it in the same unit of work as the create.
     *
     * @throws DatastoreErrorException
     */
    public function markNotYetLive(int $programId): void
    {
        try {
            $this->configs->setConfig('program', (string) $programId, self::CONFIG_KEY, gmdate('Y-m-d H:i:s'));
        } catch (DatastoreErrorException $e) {
            $this->fail($e, $programId, 'write');
        }
    }

    /**
     * Removes the mark when the program first becomes `active` or `inactive`.
     * ProgramStatusWriter::write() calls it in the same unit of work as that
     * status write, only for a program the guard read as never live. Removing
     * a mark that isn't there does nothing.
     *
     * @throws DatastoreErrorException
     */
    public function clearNotYetLive(int $programId): void
    {
        try {
            $this->configs->deleteConfig('program', (string) $programId, self::CONFIG_KEY);
        } catch (DatastoreErrorException $e) {
            $this->fail($e, $programId, 'remove');
        }
    }

    /**
     * Logs the failure with the program id and the operation, then throws it.
     *
     * @throws DatastoreErrorException
     */
    protected function fail(DatastoreErrorException $e, int $programId, string $operation): never
    {
        $this->logger->logException(
            $e,
            sprintf('Could not %s the notYetLive mark of program %d to keep its status and mark together.', $operation, $programId),
            ['programId' => $programId]
        );

        throw $e;
    }
}
