<?php

namespace Siren\WordPress\Integration\Repairs;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Application\Application;
use Siren\Core\Packages\Interfaces\Composition;
use Siren\Utilities\Core\Interfaces\RepairAction;
use Siren\Jobs\Core\Interfaces\JobContext;

/**
 * Re-runs the Siren install routine, creating any missing tables.
 *
 * Uses {@see Application::install()} directly — the plugin's top-level
 * install entrypoint is self-contained (it boots its own container,
 * loads the WordPress integration, runs every domain's table creator),
 * so the repair does not need a separate strategy to call it through. It
 * installs the tables of the packages this build chose, which the
 * application bound when it booted.
 * `CREATE TABLE IF NOT EXISTS` is idempotent, so it is safe to fire
 * whenever the status tab flags a table as missing.
 */
class InstallMissingTablesRepair implements RepairAction
{
    public function __construct(
        protected LoggerStrategy $logger,
        protected Composition $composition,
    ) {
    }

    public static function getId(): string
    {
        return 'install-missing-tables';
    }

    public function getLabel(): string
    {
        return 'Install missing tables';
    }

    public function getDescription(): string
    {
        return 'Runs the Siren install routine against the current database. Existing tables are left alone; any missing ones are created.';
    }

    public function getArgs(): array
    {
        return [];
    }

    public function run(array $args, JobContext $context): string
    {
        // Install is a single, fast pass — no batching or continueAs.
        try {
            (new Application($this->composition))->install();
        } catch (\Exception $e) {
            $this->logger->logException($e);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            throw new \RuntimeException(\esc_html('Install failed: ' . $e->getMessage()), 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
        return 'Install completed. Refresh the status report to see updated counts.';
    }
}
