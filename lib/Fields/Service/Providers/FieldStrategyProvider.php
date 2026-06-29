<?php

namespace Siren\Fields\Service\Providers;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Interfaces\FieldStrategy;
use Siren\Fields\Core\Interfaces\FieldStrategyResolver;
use Siren\Fields\Core\Registries\FieldStrategyRegistry;

/**
 * Lazy-initializing provider over {@see FieldStrategyRegistry}. On first
 * `getStrategy` call, broadcasts {@see FieldStrategyRegistryInitiated} so
 * per-domain listeners can populate their strategy declarations; subsequent
 * calls hit the populated registry directly.
 */
class FieldStrategyProvider implements FieldStrategyResolver
{
    protected EventStrategy $events;
    protected FieldStrategyRegistry $registry;
    protected bool $ran = false;

    public function __construct(EventStrategy $events, FieldStrategyRegistry $registry)
    {
        $this->events = $events;
        $this->registry = $registry;
    }

    public function getStrategy(string $fieldName): ?FieldStrategy
    {
        $value = $this->initRegistry()->registry->get($fieldName);

        return $value instanceof FieldStrategy ? $value : null;
    }

    private function initRegistry(): self
    {
        if (!$this->ran) {
            $this->events->broadcast(new FieldStrategyRegistryInitiated($this->registry));
            $this->ran = true;
        }

        return $this;
    }
}
