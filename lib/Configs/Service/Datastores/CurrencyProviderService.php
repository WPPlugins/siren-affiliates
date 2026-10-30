<?php

namespace Siren\Configs\Service\Datastores;

use Siren\Configs\Core\Interfaces\PlatformDefaultCurrency;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService as CurrencyProviderServiceInterface;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;
use Siren\Configs\Core\Interfaces\CustomCurrencyLookup;
use Siren\Configs\Service\Registries\CurrencyRegistry;

/**
 * Answers which currencies exist.
 *
 * Two kinds of currency sit behind it, and they are kept apart on purpose.
 *
 * The registry holds the currencies that are the same for everyone in the
 * process: the built-in ones, and any a platform integration registers. It is
 * filled once, the first time it is needed.
 *
 * A currency an org defined itself is never put in the registry. It comes
 * from {@see CustomCurrencyLookup} each time it is asked for. The registry is
 * filled once per process, and a worker serves many orgs in one process, so
 * custom currencies loaded into it belonged to whichever org happened to ask
 * first. Every other org then had its own currencies missing: a distributor
 * paying in points had its obligations issued in the default currency
 * instead. Custom currencies are an Essentials feature, so an edition
 * without them has none to add.
 *
 * @see docs/architecture/currency-formatting.md
 */
class CurrencyProviderService implements CurrencyProviderServiceInterface
{
    protected ConfigDatastore $datastore;
    protected LoggerStrategy $logger;
    protected CurrencyRegistry $registry;
    private bool $registryInitiated = false;
    /** The stand-in default, once the setting proved unreadable in this request. */
    private ?string $unreadableDefault = null;
    protected EventStrategy $events;
    protected CustomCurrencyLookup $customCurrencies;

    public function __construct(
        ConfigDatastore $datastore,
        LoggerStrategy $loggerStrategy,
        CurrencyRegistry $registry,
        EventStrategy $events,
        CustomCurrencyLookup $customCurrencies,
        protected ?PlatformDefaultCurrency $platformCurrency = null
    ) {
        $this->customCurrencies = $customCurrencies;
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
        $code = strtoupper($currencyCode);

        return $this->initRegistry()->registry->get($code) ?? $this->customCurrencies->find($code);
    }

    /**
     * @inheritDoc
     */
    public function resolveCurrency(?string $currencyCode): Currency
    {
        $code = strtoupper(trim((string) $currencyCode));

        // Rows written before the API tracked a real code carry '' or 'currency'.
        if ($code === '' || $code === 'CURRENCY') {
            return $this->getDefaultCurrency() ?? new Currency('USD', '$', 'before', 'US Dollar');
        }

        return $this->getCurrencyFromCode($code) ?? new Currency($code, $code, 'after', $code);
    }

    /**
     * @inheritDoc
     */
    public function getDefaultCurrency(): ?Currency
    {
        if ($this->unreadableDefault !== null) {
            return $this->getCurrencyFromCode($this->unreadableDefault);
        }

        try {
            $currencyCode = $this->datastore->getConfigValue('commerce', 'currencyCode', 'default', 'USD');
        } catch (DatastoreErrorException $e) {
            // A site that reads its settings from Siren Cloud cannot read
            // this one. The platform's own currency stands in for it, for
            // the rest of the request.
            $currencyCode = $this->unreadableDefault = $this->platformCurrency?->getCurrencyCode() ?? 'USD';
            $this->logger->warning('The default currency setting could not be read, so the store currency is used.', [
                'currency' => $currencyCode,
                'reason' => $e->getMessage(),
            ]);
        }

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
        return array_map('strval', array_keys($this->getCurrencies()));
    }

    /**
     * @inheritDoc
     */
    public function getBuiltInCurrencyIdentifiers(): array
    {
        return array_map('strval', array_keys($this->initRegistry()->registry->getAll()));
    }

    /**
     * @inheritDoc
     */
    public function getCurrencies(): array
    {
        // A registered code wins. The create endpoint refuses a custom code that is already registered.
        return $this->initRegistry()->registry->getAll() + $this->customCurrencies->all();
    }
}