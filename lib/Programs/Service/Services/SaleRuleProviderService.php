<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Programs\Core\Events\SaleRuleRegistryInitiated;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Core\Registries\SaleRuleRegistry;

/**
 * Raises {@see SaleRuleRegistryInitiated} the first time a request asks for
 * the sale rules, then answers from the registry for the rest of it, as
 * {@see PostConversionActionStrategyProvider} does for its actions.
 */
class SaleRuleProviderService implements SaleRuleProvider
{
    protected SaleRuleRegistry $registry;
    protected bool $initiated = false;

    public function __construct(protected EventStrategy $events)
    {
        $this->registry = new SaleRuleRegistry();
    }

    /** @inheritDoc */
    public function get(string $id): ?SaleRule
    {
        $rule = $this->init()->registry->get($id);

        return $rule instanceof SaleRule ? $rule : null;
    }

    /** @inheritDoc */
    public function getKeys(): array
    {
        return array_values(array_map('strval', $this->init()->registry->getKeys()));
    }

    /** @inheritDoc */
    public function getAll(): array
    {
        return array_values(array_filter(
            $this->init()->registry->getAll(),
            static fn($rule): bool => $rule instanceof SaleRule
        ));
    }

    /**
     * Forgets the registered rules, so the next ask raises the event again,
     * as a new request does.
     */
    public function forget(): void
    {
        $this->registry = new SaleRuleRegistry();
        $this->initiated = false;
    }

    protected function init(): self
    {
        if (!$this->initiated) {
            $this->initiated = true;
            $this->events->broadcast(new SaleRuleRegistryInitiated($this->registry));
        }

        return $this;
    }
}
