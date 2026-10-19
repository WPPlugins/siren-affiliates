<?php

namespace Siren\Incentives\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Incentives\Engine\Core\Handlers\RejectObligations;

/**
 * The Incentives engine: rejecting a rejected conversion's obligations.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ConversionRejected::class => RejectObligations::class,
        ];
    }
}
