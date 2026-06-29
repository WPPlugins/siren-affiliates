<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Service\Contributors\ClosureUtilitiesInfoContributor;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;

/**
 * Contributes the Program groups count to the Utilities info panel.
 *
 * @implements CanHandle<UtilitiesInfoRequested>
 */
class RegisterProgramGroupsUtilitiesCounts implements CanHandle
{
    public function __construct(
        protected ProgramGroupDatastore $datastore,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof UtilitiesInfoRequested) {
            return;
        }
        $event->addContributor(new ClosureUtilitiesInfoContributor(
            'programGroups',
            'Program groups',
            fn (): array => $this->safeCount(),
        ));
    }

    /**
     * Returns the row the debug contributor should render: either a count
     * or an error message. Emitting the error inline keeps the row visible
     * in the panel (with context) instead of hiding behind a -1 sentinel
     * that renders as "-1 rows" and tells no one what broke.
     *
     * @return array{count?: int, error?: string}
     */
    protected function safeCount(): array
    {
        try {
            return ['count' => (int) $this->datastore->countAndWhere([])];
        } catch (\Exception $e) {
            $this->logger->logException($e);
            return ['error' => $e->getMessage()];
        }
    }
}
