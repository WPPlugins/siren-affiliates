<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Registries\SaleRuleRegistry;

/**
 * Raised the first time a request asks for the sale rules, so each edition
 * can register its own.
 *
 * Core registers the first rule. Another joins with one listener calling
 * {@see addRule()}, and nothing else changes: the settings, the route, the
 * API fields and the recipes all read the registry.
 */
final class SaleRuleRegistryInitiated implements Event
{
    public function __construct(protected readonly SaleRuleRegistry $registry)
    {
    }

    /**
     * Registers a rule under its id. A rule registered later under the same
     * id replaces the earlier one.
     */
    public function addRule(SaleRule $rule): void
    {
        $this->registry->set($rule->getId(), fn() => $rule);
    }

    /**
     * Removes a rule a lower tier registered.
     */
    public function deleteRule(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'sale_rule_registry_initiated';
    }
}
