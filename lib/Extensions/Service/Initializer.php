<?php

namespace Siren\Extensions\Service;

use Siren\Vendor\PHPNomad\Core\Facades\Event;
use Siren\Vendor\PHPNomad\Core\Facades\Logger;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Extensions\Core\Events\ExtensionInit;
use Siren\Extensions\Core\Facades\Extensions;
use Siren\Extensions\Core\Interfaces\ExtensionStorageService;
use Siren\Extensions\Service\Listeners\RegisterExtensionStatusContributors;
use Siren\Extensions\Service\Services\ExtensionRegistryService;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, Loadable, HasFacades
{
    use HasSettableContainer;
    use CanLoadInitializers;

    public function getClassDefinitions(): array
    {
        return [
            ExtensionRegistryService::class => ExtensionStorageService::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            StatusReportRequested::class => [
                RegisterExtensionStatusContributors::class,
            ],
        ];
    }

    public function load(): void
    {
        Event::attach(ExtensionInit::class, function () {
            try {
                $this->initializers = $this->container->get(ExtensionStorageService::class)->getExtensions();
                $this->loadInitializers();
            } catch (DiException $e) {
                Logger::logException($e);
            }
        });
    }

    public function getFacades(): array
    {
        return [
            Extensions::instance()
        ];
    }
}