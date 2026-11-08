<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel;

use Siren\Vendor\PHPNomad\Console\Interfaces\ConsoleStrategy as ConsoleStrategyInterface;
use Siren\Vendor\PHPNomad\Console\Interfaces\OutputStrategy as OutputStrategyInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\ActionBindingStrategy as ActionBindingStrategyInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy as EventStrategyInterface;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response as ResponseInterface;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CachePolicy as CachePolicyInterface;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy as CacheStrategyInterface;
use Siren\Vendor\PHPNomad\Rest\Interfaces\RestStrategy as RestStrategyInterface;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\Novatorius\Kernel\Console\ConsoleOutputStrategy;
use Siren\Vendor\Novatorius\Kernel\Http\Response;
use Siren\Vendor\Novatorius\Kernel\Strategies\ActionBindingStrategy;
use Siren\Vendor\Novatorius\Kernel\Strategies\ConsoleStrategy;
use Siren\Vendor\Novatorius\Kernel\Strategies\DefaultCachePolicy;
use Siren\Vendor\Novatorius\Kernel\Strategies\EventStrategy;
use Siren\Vendor\Novatorius\Kernel\Strategies\InMemoryCacheStrategy;
use Siren\Vendor\Novatorius\Kernel\Strategies\RestStrategy;

/**
 * Binds the kernel's generic runtime implementations. App-specific bindings
 * (fetch strategy, database/platform config providers) stay in the consuming
 * application's own initializer.
 */
class KernelInitializer implements HasClassDefinitions
{
    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        return [
            Response::class => ResponseInterface::class,
            RestStrategy::class => RestStrategyInterface::class,
            EventStrategy::class => EventStrategyInterface::class,
            ActionBindingStrategy::class => ActionBindingStrategyInterface::class,
            ConsoleStrategy::class => ConsoleStrategyInterface::class,
            ConsoleOutputStrategy::class => OutputStrategyInterface::class,
            InMemoryCacheStrategy::class => CacheStrategyInterface::class,
            DefaultCachePolicy::class => CachePolicyInterface::class,
        ];
    }
}
