<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Database\Service\Services\AliasHolderIndexCheck;

/**
 * Runs the one-holder-per-code check again on each admin page load while
 * the index is missing, so it is added on the first load after the admin
 * settles the last shared code, and the notice goes away.
 *
 * It does nothing once the check has passed, and skips background requests.
 *
 * @implements CanHandle<\Siren\WordPress\Core\Events\AdminReady>
 */
class RetryTrackingCodeIndex implements CanHandle
{
    public function __construct(protected AliasHolderIndexCheck $check)
    {
    }

    public function handle(Event $event): void
    {
        if (wp_doing_ajax() || wp_doing_cron() || !$this->check->isPending()) {
            return;
        }

        $this->check->run();
    }
}
