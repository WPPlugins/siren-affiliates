<?php

namespace Siren\Notes\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Notes\Core\Services\StoredMemberAddressCleanup;

/**
 * Takes the member addresses out of older notes on a WordPress store.
 *
 * Until 2026-11-05 a note stored the address of the member who acted in its
 * content. The feed already hides those addresses and reads the member's
 * record instead. This removes them from the table, once, when the store
 * updates to the release that brings it. Each affected note is rewritten the
 * way the current writer stores it, so it reads the same ({@see StoredMemberAddressCleanup}).
 *
 * The cleanup reads the notes in batches and changes only the notes that hold
 * an address, so a note that was not rewritten stays out of it and the routine
 * is safe to run again.
 *
 * Siren Cloud has no version gate. It runs the same cleanup on boot, org by
 * org ({@see \Siren\SaaS\Database\StripStoredMemberAddresses}).
 */
class RemoveStoredMemberAddresses implements UpgradeRoutine
{
    public function __construct(
        protected StoredMemberAddressCleanup $cleanup,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The release after 3.6.268, the last one tagged. A routine runs only when
     * its target is after the stored version, so a store on 3.6.268 runs it.
     */
    public static function getTargetVersion(): string
    {
        return '3.6.269';
    }

    public function up(): void
    {
        try {
            $changed = $this->cleanup->run();
        } catch (\Throwable $e) {
            // The table may not exist yet on a first install. Nothing to clean.
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));

            return;
        }

        if ($changed > 0) {
            $this->logger->info(sprintf('Removed the member address from %d notes.', $changed));
        }
    }
}
