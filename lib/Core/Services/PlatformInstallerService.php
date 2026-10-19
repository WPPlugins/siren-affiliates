<?php

namespace Siren\Core\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Loader\Exceptions\LoaderException;
use Siren\Core\Installer as SirenInstaller;
use Siren\Core\Interfaces\PlatformInstaller;
use Siren\Core\Packages\Interfaces\Composition;

/**
 * @see \Siren\Core\Interfaces\PlatformInstaller
 */
class PlatformInstallerService implements PlatformInstaller
{
    /**
     * @param Composition $composition The packages the running build chose,
     *     which its application binds when it boots.
     */
    public function __construct(protected InstanceProvider $container, protected Composition $composition)
    {
    }

    /**
     * @throws LoaderException
     */
    public function install(): void
    {
        $installer = new SirenInstaller($this->composition);
        $installer->setContainer($this->container);
        $installer->load();
    }
}
