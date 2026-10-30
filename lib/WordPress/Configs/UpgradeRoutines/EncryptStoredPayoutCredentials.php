<?php

namespace Siren\WordPress\Configs\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastoreHandler;
use Siren\Configs\Core\Interfaces\ConfigValueProtector;
use Siren\Configs\Core\Models\Config;
use Siren\Configs\Database\Service\Datastores\Config\ConfigsTable;
use Siren\WordPress\Configs\Services\WordPressConfigValueProtector;

/**
 * Encrypts the payout credentials a WordPress site stored in plain text
 * before it encrypted them: the Stripe secret key, the Stripe webhook
 * signing secret, and the PayPal client secret.
 *
 * It first widens the settings table's value column, which a site installed
 * before Cloud encrypted credentials still has at 255 characters, so a sealed
 * value is never cut short. When the column cannot be widened it stops and
 * leaves every stored credential as it is, still readable.
 *
 * Each credential still in plain text is read and saved again, which seals
 * it. A credential already sealed with the active key is left alone, so
 * running it twice changes nothing. One that fails is logged by its setting
 * and the exception's class, never its value or the database's message, and
 * the rest still run.
 *
 * @see WordPressConfigValueProtector
 */
class EncryptStoredPayoutCredentials implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ConfigsTable $table,
        protected TableUpdateStrategy $strategy,
        protected ConfigDatastoreHandler $handler,
        protected ConfigDatastore $configs,
        protected ConfigValueProtector $protector,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.264';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (\Throwable $e) {
            $this->logger->error(
                'Siren could not widen its settings table, so stored payout credentials were left unencrypted for now. ('
                . get_class($e) . ')'
            );

            return;
        }

        $encrypted = 0;

        foreach (WordPressConfigValueProtector::SEALED as [$type, $subtype, $key]) {
            try {
                if ($this->encrypt($type, $subtype, $key)) {
                    $encrypted++;
                }
            } catch (\Throwable $e) {
                $this->logger->error("Siren could not encrypt the stored {$type}/{$subtype}/{$key} payout credential. (" . get_class($e) . ')');
            }
        }

        if ($encrypted > 0) {
            $this->logger->info(sprintf('Siren encrypted %d stored payout credentials.', $encrypted));
        }
    }

    /**
     * Seals one credential when it is still plain text.
     *
     * @return bool Whether it was written again.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function encrypt(string $type, string $subtype, string $key): bool
    {
        $rows = $this->handler->whereStored([[
            'type' => 'AND',
            'clauses' => [
                ['column' => 'type', 'operator' => '=', 'value' => $type],
                ['column' => 'subtype', 'operator' => '=', 'value' => $subtype],
                ['column' => 'configKey', 'operator' => '=', 'value' => $key],
            ],
        ]], 1);

        $row = $rows[0] ?? null;

        if (!$row instanceof Config) {
            return false;
        }

        $stored = $row->getValue();

        if (!$this->protector->needsProtection($type, $subtype, $key, $stored)) {
            return false;
        }

        $plain = $this->protector->reveal($type, $subtype, $key, $stored);

        if (!is_string($plain) || $plain === '') {
            return false;
        }

        $this->configs->setConfig($type, $subtype, $key, $plain);

        return true;
    }
}
