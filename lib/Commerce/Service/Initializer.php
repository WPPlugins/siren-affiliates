<?php

namespace Siren\Commerce\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Commerce\Service\Listeners\RegisterCommerceStatusContributors;
use Siren\Utilities\Core\Events\StatusReportRequested;

/**
 * Service-layer initializer for the Commerce domain. Commerce itself is
 * largely interfaces and value objects; this exists so Commerce owns its
 * own Utilities registrations instead of piggybacking on Configs.
 */
final class Initializer implements CanSetContainer, HasListeners
{
    use HasSettableContainer;

    public function getListeners(): array
    {
        return [
            StatusReportRequested::class => [
                RegisterCommerceStatusContributors::class,
            ],
        ];
    }
}
