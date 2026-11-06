<?php

namespace Siren\Properties\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;

/**
 * Whether Siren emails a moved store's collaborators about the move once the
 * store has switched over, the organization's "Email my collaborators about
 * the move".
 *
 * It is on until an admin turns it off. Off, the move sends no email, and
 * the Collaborators screen offers to send it when the merchant is ready
 * ({@see MovedCollaboratorEmails}).
 */
class MoveEmailSetting
{
    protected const TYPE = 'migration';
    protected const SUBTYPE = 'org';
    protected const KEY = 'emailCollaborators';

    public function __construct(protected ConfigDatastore $configs)
    {
    }

    /**
     * Whether the move emails collaborators. A setting nobody has changed is
     * on. A setting that can't be read is neither, so the caller sends nothing
     * and settles nothing, and tries again later.
     *
     * @throws DatastoreErrorException
     */
    public function isOn(): bool
    {
        try {
            return (string) $this->configs->getConfigValue(self::TYPE, self::SUBTYPE, self::KEY, '1') !== '0';
        } catch (\Throwable $e) {
            throw new DatastoreErrorException('Could not read whether the move emails collaborators.', 0, $e);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    public function set(bool $on): void
    {
        $this->configs->setConfig(self::TYPE, self::SUBTYPE, self::KEY, $on ? '1' : '0');
    }
}
