<?php

namespace Siren\Configs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Service\Registries\CurrencyRegistry;

class CurrencyRegistryInitiated implements Event
{
    protected CurrencyRegistry $registry;

    public function __construct(CurrencyRegistry $registry)
    {
        $this->registry = $registry;
    }

    /**
     * Removes a currency from the registry by its identifier.
     *
     * @param string $id The currency identifier to remove from the registry.
     * @return void
     * @see CurrencyRegistry::delete()
     */
    public function deleteCurrency(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a currency resolver in the registry for the specified field identifier.
     *
     * @param string $field The field identifier to register the currency under.
     * @param callable(): Currency $resolver The callable that creates and returns a Currency instance.
     * @return void
     */
    public function addCurrency(string $field, callable $resolver): void
    {
        $this->registry->set($field, $resolver);
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'currency_registry_initiated';
    }
}