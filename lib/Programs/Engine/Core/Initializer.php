<?php

namespace Siren\Programs\Engine\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Programs\Engine\Core\Listeners\DispatchPostConversionActions;

/**
 * The Programs engine's Core half: the listeners and handlers that do its
 * engine work.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            // Single choke point for all post-approval side effects on the program side. The
            // registry is empty by default — strategies must register on
            // PostConversionActionRegistryInitiated to be dispatched.
            ConversionApproved::class => DispatchPostConversionActions::class,
        ];
    }
}
