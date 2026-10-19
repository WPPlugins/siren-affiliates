<?php

namespace Siren\Collaborators\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Collaborators\Engine\Service\Listeners\CancelExpiredEngagements;
use Siren\Conversions\Core\Events\ConversionInit;

/**
 * The Collaborators engine: the listener that cancels a collaborator's
 * expired engagements before a conversion is awarded.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ConversionInit::class => CancelExpiredEngagements::class,
        ];
    }
}
