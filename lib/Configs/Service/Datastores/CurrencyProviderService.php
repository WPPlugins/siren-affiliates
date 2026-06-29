<?php

namespace Siren\Configs\Service\Datastores;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService as CurrencyProviderServiceInterface;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;
use Siren\Configs\Service\Registries\CurrencyRegistry;

class CurrencyProviderService implements CurrencyProviderServiceInterface
{
    protected ConfigDatastore $datastore;
    protected LoggerStrategy $logger;
    protected CurrencyRegistry $registry;
    private bool $registryInitiated = false;
    protected EventStrategy $events;

    public function __construct(ConfigDatastore $datastore, LoggerStrategy $loggerStrategy, CurrencyRegistry $registry, EventStrategy $events)
    {
        $this->logger = $loggerStrategy;
        $this->datastore = $datastore;
        $this->registry = $registry;
        $this->events = $events;
    }

    /**
     * Sets up the currency registry.
     *
     * @return $this
     */
    private function initRegistry()
    {
        if(!$this->registryInitiated) {
            $this->events->broadcast(new CurrencyRegistryInitiated($this->registry));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getCurrencyFromCode(string $currencyCode): ?Currency
    {
        return $this->initRegistry()->registry->get(strtoupper($currencyCode));
    }

    /**
     * @inheritDoc
     */
    public function getDefaultCurrency(): ?Currency
    {
        $currencyCode = $this->datastore->getConfigValue('commerce', 'currencyCode', 'default', 'USD');

        return $this->getCurrencyFromCode($currencyCode);
    }

    /**
     * @inheritDoc
     */
    public function setCurrency(Currency $currency)
    {
        try {
            $this->datastore->setConfig('commerce', 'currencyCode', 'default', $currency->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @inheritDoc
     */
    public function getCurrencyIdentifiers(): array
    {
        return $this->initRegistry()->registry->getKeys();
    }

    /**
     * @inheritDoc
     */
    public function getCurrencies(): array
    {
        return $this->initRegistry()->registry->getAll();
    }
}