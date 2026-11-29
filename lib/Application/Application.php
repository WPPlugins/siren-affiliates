<?php

namespace Siren\Application;

use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;
use Siren\Vendor\PHPNomad\Core\Bootstrap\CoreInitializer as PHPNomadCoreInitializer;
use Siren\Vendor\PHPNomad\Di\Container\Container;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies\WordPressInitializer;
use Siren\Vendor\PHPNomad\Loader\Bootstrapper;
use Siren\Core\Facades\SirenInstanceProvider;
use Siren\Vendor\PHPNomad\Loader\Exceptions\LoaderException;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Core\Installer as SirenBasicInstaller;
use Siren\Core\Loader as SirenBasicLoader;
use Siren\Core\Packages\Enums\PackageSlot;
use Siren\Core\Packages\Interfaces\Composition;
use Siren\Core\Packages\Interfaces\RemoteStorageOnly;
use Siren\Core\Packages\Services\PackageInitializers;
use Siren\Module\Core\Initializer as ModuleInitializer;
use Siren\WordPress\Core\Strategies\Initializer as SirenWordPressInitializer;
use Siren\WordPress\Integration\Strategies\Initializer as SirenWordPressStrategies;
use Siren\WordPress\Integration\Loader as SirenWordPressIntegration;
use Siren\WordPress\Integration\PlatformOverrides;

final class Application
{
    use WithInstanceCache;

    /**
     * @param Composition $composition The build's choice of packages, from
     *     the build's own composition root, such as
     *     {@see \Siren\LiteApplication\Composition}.
     */
    public function __construct(protected readonly Composition $composition)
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

    /**
     * The initializers every WordPress build boots first, in load order. The
     * WordPress REST strategy's binding loads after the vendor's
     * WordPressInitializer, which binds the vendor's strategy and the
     * Response it needs, and after Siren's WordPress core initializer, which
     * binds the namespace it needs.
     *
     * @return list<object>
     */
    protected function getBaseInitializers(): array
    {
        return [
            new PHPNomadCoreInitializer(),
            new WordPressInitializer(),
            new SirenWordPressInitializer(),
            new SirenWordPressStrategies(),
            new ModuleInitializer(),
        ];
    }

    protected function initBaseDependencies()
    {
        // Siren's own container, for code that can't take it by injection.
        // PHPNomad's facades are shared with every other plugin built on
        // PHPNomad, and the one that boots last owns them.
        SirenInstanceProvider::instance()->setContainer($this->getContainer());

        (new Bootstrapper($this->getContainer(), ...$this->getBaseInitializers()))->load();

        // Code that boots the application again, such as the repair that
        // reinstalls missing tables, needs the same choice of packages.
        $this->getContainer()->bindFactory(Composition::class, fn() => $this->composition);

        // A build that keeps no Siren records of its own reads them all from
        // Siren Cloud. Bound before any loader asks.
        if ($this->composition instanceof RemoteStorageOnly) {
            foreach ($this->composition->getRemoteStorageBindings() as $concrete => $abstract) {
                $this->getContainer()->bind($concrete, $abstract);
            }
        }
    }

    /**
     * The loaders that compose a WordPress install, in load order.
     *
     * Container bindings are last-write-wins, so this order is behavior: the
     * WordPress integration loads first, then Core — whose initializers
     * declare the platform-agnostic defaults — then the tier loaders.
     *
     * @param object ...$loaders Tier-specific initializers.
     * @return list<object> Initializers of every kind the bootstrapper
     *     loads, not only loadable ones: a remote storage initializer, for
     *     one, only declares bindings and listeners.
     */
    protected function getLoaders(...$loaders): array
    {
        return [
            new SirenWordPressIntegration($this->composition),
            new SirenBasicLoader($this->composition),
            // A split domain the edition names, such as Plus, loads every
            // package the build chose for it in that place.
            ...(new PackageInitializers($this->composition))->expand($loaders),
            // Last on purpose: re-declares the platform bindings that Core
            // or a tier would otherwise replace.
            new PlatformOverrides(),
            // After everything, and only in a build that chose remote
            // storage: the shared Cloud datastores, then each domain's
            // remote package, so every datastore handler reads Cloud.
            ...(new PackageInitializers($this->composition))->forSlot(PackageSlot::Cloud),
        ];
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
            ...$this->getLoaders(...$loaders)
        ))->load();

        do_action('siren_ready');
    }

    /**
     * Installs the application into this application's own container, after
     * {@see init()} booted it in the same request.
     *
     * The Siren Cloud connector installs on its first request of its own when
     * a running edition held its install back at activation. Booting a
     * second application for that, as {@see install()} does, would load the
     * WordPress integration again into a container without the services the
     * full boot binds, and its listeners would answer the request's own
     * events, such as `plugins_loaded`, beside the booted ones. This runs
     * only the installers, which create tables and register nothing, with
     * the bindings the boot already made. It runs while the plugin file
     * loads, so the tables exist before any hook fires.
     *
     * @param Loadable ...$loaders Tier-specific installers, as for {@see install()}.
     * @return void
     * @throws LoaderException
     */
    public function installAfterInit(Loadable ...$loaders): void
    {
        $installers = [
            ...(new PackageInitializers($this->composition))->expand($loaders),
            new SirenBasicInstaller($this->composition),
        ];

        (new Bootstrapper(
            $this->getContainer(),
            ...$installers
        ))->load();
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
            new SirenWordPressIntegration($this->composition),
            ...(new PackageInitializers($this->composition))->expand($loaders),
            new SirenBasicInstaller($this->composition),
        ];

        (new Bootstrapper(
            $this->getContainer(),
            ...$installers
        ))->load();
    }
}
