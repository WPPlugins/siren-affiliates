<?php

namespace Siren\Application;

use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;
use Siren\Vendor\PHPNomad\Core\Bootstrap\CoreInitializer as PHPNomadCoreInitializer;
use Siren\Vendor\PHPNomad\Di\Container\Container;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies\WordPressInitializer;
use Siren\Vendor\PHPNomad\Loader\Bootstrapper;
use Siren\Vendor\PHPNomad\Loader\Exceptions\LoaderException;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Core\Installer as SirenBasicInstaller;
use Siren\Core\Loader as SirenBasicLoader;
use Siren\Module\Core\Initializer as ModuleInitializer;
use Siren\WordPress\Core\Strategies\Initializer as SirenWordPressInitializer;
use Siren\WordPress\Integration\Loader as SirenWordPressIntegration;

final class Application
{
    use WithInstanceCache;

    public function __construct()
    {
        if(!defined("SIREN_CACHE")){
            define("SIREN_CACHE", false);
        }
    }

    /**
     * Gets a new container instance.
     *
     * @return Container
     */
    protected function getContainer(): Container
    {
        return $this->getFromInstanceCache(Container::class, fn() => new Container());
    }

    protected function initBaseDependencies()
    {
        (new Bootstrapper(
            $this->getContainer(),
            new PHPNomadCoreInitializer(),
            new WordPressInitializer(),
            new SirenWordPressInitializer(),
            new ModuleInitializer()
        ))->load();
    }

    /**
     * Sets up the application.
     *
     * @param mixed ...$loaders
     * @return void
     * @throws LoaderException
     */
    public function init(...$loaders): void
    {
        $this->initBaseDependencies();

        (new Bootstrapper(
            $this->getContainer(),
            new SirenWordPressIntegration(),
            new SirenBasicLoader(),
            ...$loaders
        ))->load();

        do_action('siren_ready');
    }

    /**
     * Installs the application.
     *
     * Runs on plugin activation to set up database tables and options. Tier
     * plugins (Essentials, Plus, Pro, …) pass their own Installer as an
     * additional loader so tier-specific tables only get created when that
     * tier activates — Lite installs do not create Essentials/Plus/Pro
     * tables.
     *
     * @param Loadable ...$loaders Tier-specific installers to run alongside
     *                             the shared SirenBasicInstaller.
     * @return void
     * @throws LoaderException
     */
    public function install(Loadable ...$loaders): void
    {
        $this->initBaseDependencies();

        $installers = [
            new SirenWordPressIntegration(),
            ...$loaders,
            new SirenBasicInstaller(),
        ];

        (new Bootstrapper(
            $this->getContainer(),
            ...$installers
        ))->load();
    }
}
