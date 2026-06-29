<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Core\Interfaces\PlatformInstaller;
use Siren\Core\Interfaces\VersionProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Events\PlatformUpdateRequested;
use Siren\Vendor\PHPNomad\Update\Interfaces\StoredVersionDatastore;

class MaybeUpdatePlatform implements CanHandle
{
    public function __construct(
        protected VersionProvider $versionProvider,
        protected StoredVersionDatastore $storedVersionProvider,
        protected EventStrategy $event,
        protected LoggerStrategy $logger,
        protected PlatformInstaller $installer
    ) {
    }

    protected function getCurrentVersion(): string
    {
        $current = $this->storedVersionProvider->getStoredVersion();

        // No stored version means the install predates the version-tracking
        // introduced in 1.1.0. Anchor to that floor so `version_compare` can
        // still decide whether an upgrade is needed.
        if (!$current) {
            $current = '1.1.0';
            $this->storedVersionProvider->updateStoredVersion($current);
        }

        return $current;
    }

    public function handle(Event $event): void
    {
        $new = $this->versionProvider->getVersion();
        $current = $this->getCurrentVersion();

        if (version_compare($current, $new, '<') === false) {
            return;
        }

        // Re-run the installer so tables introduced between $current and $new
        // exist before any upgrade routine (or normal request) tries to query
        // them. WordPress does not re-fire register_activation_hook on plugin
        // file replacement, so without this heal-on-upgrade, sites that
        // auto-update or upload a fresh zip stay on the old schema until the
        // user manually deactivates/reactivates. `CREATE TABLE IF NOT EXISTS`
        // is idempotent. We catch \Throwable because partial class loads
        // during an upgrade can surface as \Error, not just \Exception, and
        // neither should take the site down — the next request retries
        // because the stored version is not bumped on failure.
        try {
            $this->installer->install();
        } catch (\Throwable $e) {
            $this->logger->error(
                'Siren table installer failed during version bump: ' . $e->getMessage(),
                [
                    'from' => $current,
                    'to' => $new,
                    'exception' => get_class($e),
                    'trace' => $e->getTraceAsString(),
                ]
            );
            return;
        }

        $this->event->broadcast(new PlatformUpdateRequested($current, $new));
        $this->storedVersionProvider->updateStoredVersion($new);
    }
}
