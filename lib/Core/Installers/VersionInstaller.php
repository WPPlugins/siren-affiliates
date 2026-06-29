<?php

namespace Siren\Core\Installers;

use Siren\Core\Interfaces\VersionProvider;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\PHPNomad\Update\Interfaces\StoredVersionDatastore;

class VersionInstaller implements Loadable, CanSetContainer
{
    use HasSettableContainer;

    /**
     * Sets the project version if it's not set.
     * @return void
     */
    public function load(): void
    {
        $versionProvider = $this->container->get(VersionProvider::class);
        $versionDatastore = $this->container->get(StoredVersionDatastore::class);
        $storedVersion = $versionDatastore->getStoredVersion();

        if(!$storedVersion){
            $current = $versionProvider->getVersion();
            $versionDatastore->updateStoredVersion($current);
        }
    }
}