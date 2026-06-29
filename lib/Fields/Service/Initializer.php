<?php

namespace Siren\Fields\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Fields\Core\Interfaces\FieldStrategyResolver;
use Siren\Fields\Service\Providers\FieldStrategyProvider;

/**
 * Wires the Fields module. Binds {@see FieldStrategyProvider} as the public
 * {@see FieldStrategyResolver}. Strategy-aware controllers compose a
 * `JsonFieldRenderInterceptor` (injected via DI), which consults the resolver
 * to render each field's strategy.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions
{
    use HasSettableContainer;

    /**
     * @return array<class-string, class-string>
     */
    public function getClassDefinitions(): array
    {
        return [
            FieldStrategyProvider::class => FieldStrategyResolver::class,
        ];
    }
}
