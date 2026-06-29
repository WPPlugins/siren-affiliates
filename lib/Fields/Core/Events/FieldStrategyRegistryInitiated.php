<?php

namespace Siren\Fields\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Interfaces\FieldStrategy;
use Siren\Fields\Core\Registries\FieldStrategyRegistry;

/**
 * Broadcast on first access of the field-strategy registry. Listeners declare
 * strategies for fields their domain owns; the registry caches those
 * declarations for the rest of the request.
 *
 * Exposes `add` only — third parties can contribute but cannot remove core
 * strategy declarations.
 */
final class FieldStrategyRegistryInitiated implements Event
{
    protected readonly FieldStrategyRegistry $registry;

    public function __construct(FieldStrategyRegistry $registry)
    {
        $this->registry = $registry;
    }

    /**
     * Declares that responses emitting `$fieldName` should be rendered
     * through the strategy at `$strategyClass`. The instance is lazily
     * constructed on first lookup and memoised per request.
     *
     * @param class-string<FieldStrategy> $strategyClass
     */
    public function add(string $fieldName, string $strategyClass): void
    {
        $this->registry->set($fieldName, fn() => new $strategyClass());
    }

    public static function getId(): string
    {
        return 'field_strategy_registry_initiated';
    }
}
