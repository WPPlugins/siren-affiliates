<?php

namespace Siren\Extensions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;
use Siren\Extensions\Service\Services\ExtensionRegistryService;
use Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy;

/**
 * Contributes the extension registry to the Utilities status report.
 *
 * Active extensions render with an "ok" status; registered-but-inactive
 * extensions render as "info" (neutral) so operators can tell at a glance
 * why dependent registries such as transaction sources are empty.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterExtensionStatusContributors implements CanHandle
{
    public function __construct(
        protected ExtensionRegistryService $extensions,
        protected UtilitiesExposurePolicy $exposure,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        // The code loaded on a shared server (Siren Cloud) is a server
        // detail, not the org's.
        if (!$this->exposure->showsServerDetails()) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'extensions',
            'Registered extensions',
            fn (): array => $this->extensions->getExtensions(),
            static function (string $id, mixed $value): ?string {
                if (!is_object($value) || !method_exists($value, 'getIsActive')) {
                    return null;
                }
                $active = (bool) $value->getIsActive();
                return get_class($value) . ($active ? ' (active)' : ' (inactive)');
            },
            null,
            static function (string $id, mixed $value): string {
                if (is_object($value) && method_exists($value, 'getIsActive') && !$value->getIsActive()) {
                    return 'info';
                }
                return 'ok';
            },
        ));
    }
}
