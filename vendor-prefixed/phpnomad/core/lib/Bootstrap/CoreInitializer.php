<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Core\Bootstrap;

use Siren\Vendor\PHPNomad\Core\Facades\Cache;
use Siren\Vendor\PHPNomad\Core\Facades\Event;
use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider as InstanceProviderFacade;
use Siren\Vendor\PHPNomad\Core\Facades\Logger;
use Siren\Vendor\PHPNomad\Core\Facades\PathResolver;
use Siren\Vendor\PHPNomad\Core\Facades\Template;
use Siren\Vendor\PHPNomad\Core\Facades\UrlResolver;
use Siren\Vendor\PHPNomad\Core\Strategies\InstanceProviderStrategy;
use Siren\Vendor\PHPNomad\Core\Strategies\Logger as LoggerStrategy;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Interfaces\HasBindings;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy as CoreLoggerStrategy;

final class CoreInitializer implements HasLoadCondition, HasFacades, HasClassDefinitions, CanSetContainer, Loadable
{
    use HasSettableContainer;

    public const REQUIRED_PHP_VERSION = '7.4';
    /**
     * @var string
     */
    protected $phpVersion;

    public function __construct()
    {
        $this->phpVersion = phpversion();
    }

    /** @inheitDoc */
    public function shouldLoad(): bool
    {
        return version_compare($this->phpVersion, static::REQUIRED_PHP_VERSION, '>=');
    }

    /**
     * @return array<Cache|Event|Logger>
     */
    public function getFacades(): array
    {
        return array(
            Logger::instance(),
            Cache::instance(),
            Event::instance(),
            Template::instance(),
            UrlResolver::instance(),
            PathResolver::instance(),
            InstanceProviderFacade::instance()
        );
    }

    /**
     * @return string[]
     */
    public function getClassDefinitions(): array
    {
        return [LoggerStrategy::class => CoreLoggerStrategy::class];
    }

    public function load(): void
    {
        if ($this->container instanceof HasBindings) {
            $this->container->bindFactory(InstanceProvider::class, fn() => new InstanceProviderStrategy($this->container));
        }
    }
}
