<?php

namespace Siren\Utilities\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Service\Contributors\SirenCoreUtilitiesContributor;

/**
 * Attaches the Siren-core build/env snapshot to every utilities-info request.
 * Per-domain row counts are contributed by each domain's own listener on the
 * same event, so Utilities stays out of the business of knowing which datastores
 * exist.
 *
 * @implements CanHandle<UtilitiesInfoRequested>
 */
class RegisterCoreUtilitiesContributors implements CanHandle
{
    public function __construct(
        protected SirenCoreUtilitiesContributor $core,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UtilitiesInfoRequested) {
            return;
        }
        $event->addContributor($this->core);
    }
}
