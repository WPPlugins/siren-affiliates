<?php

namespace Siren\Core\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Loader\Exceptions\LoaderException;
use Siren\Core\Installer as SirenInstaller;
use Siren\Core\Interfaces\PlatformInstaller;

/**
 * @see \Siren\Core\Interfaces\PlatformInstaller
 */
class PlatformInstallerService implements PlatformInstaller
{
    public function __construct(protected InstanceProvider $container)
    {
    }

    /**
     * @throws LoaderException
     */
    public function install(): void
    {
        $installer = new SirenInstaller();
        $installer->setContainer($this->container);
        $installer->load();
    }
}
