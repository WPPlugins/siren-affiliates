<?php

namespace Siren\Docs\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Docs\Service\Rest\GetDocumentationById;
use Siren\Docs\Core\Interfaces\DocumentationCache;
use Siren\Docs\Service\Strategies\PlatformDocumentationCache;

/**
 * Service initializer for the Docs domain.
 *
 * Registers:
 * - REST controllers for documentation endpoints
 * - Class definitions for dependency injection
 * - Markdown conversion strategy
 *
 * GenerateDocsMockCommand is a dev-only tool (regenerates frontend mock
 * data from sirenaffiliates.com) and is not registered here — it lives in
 * lib/Docs/Service/Commands/ and can be wired from a dev initializer if
 * someone needs to run it.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers
{
    use HasSettableContainer;

    /**
     * @inheritDoc
     */
    public function getControllers(): array
    {
        return [
            GetDocumentationById::class,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getClassDefinitions(): array
    {
        return [
            // Documentation is cached in the platform's own cache unless
            // the platform binds something else. WordPress binds transients.
            PlatformDocumentationCache::class => DocumentationCache::class,
        ];
    }
}
