<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Update\Events\PlatformUpdateRequested;
use Siren\Vendor\PHPNomad\Update\Services\UpdateService;

/**
 * @extends CanHandle<PlatformUpdateRequested>
 */
class UpdateServices implements CanHandle
{
    protected UpdateService $updateService;

    public function __construct(UpdateService $updateService)
    {
        $this->updateService = $updateService;
    }
    /**
     * @inheitDoc
     */
    public function handle(Event $event): void
    {
        if($event instanceof PlatformUpdateRequested) {
            $this->updateService->update($event->getCurrentVersion(), $event->getTargetVersion());
        }
    }
}