<?php

namespace Siren\RuleTriggers\Service;

use Siren\RuleTriggers\Core\Services\RuleTriggerArgs;
use Siren\RuleTriggers\Service\Services\RegisteredRuleTriggerRecords;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecords;
use Siren\RuleTriggers\Service\Services\StoredRuleTriggerFacts;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated;
use Siren\RuleTriggers\Core\Events\RuleTriggerUsageChanged;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerBootPolicy;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumerStorageService;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Services\RuleTriggersInUse;
use Siren\RuleTriggers\Core\Services\RuleTriggerSubjects;
use Siren\RuleTriggers\Service\Listeners\ForgetRuleTriggersInUse;
use Siren\RuleTriggers\Service\Listeners\RegisterCoreRuleTriggers;
use Siren\RuleTriggers\Service\Listeners\SubscribeRuleTriggerDispatch;
use Siren\RuleTriggers\Service\Policies\CarryOnRuleTriggerBootPolicy;
use Siren\RuleTriggers\Service\Services\RuleTriggerConsumerRegistryService;
use Siren\RuleTriggers\Service\Services\RuleTriggerRegistryService;
use Siren\RuleTriggers\Service\Strategies\SingleSiteRuleTriggerOrgScope;

/**
 * Wires the shared rule triggers on every build.
 *
 * - Binds the two storage services, `RuleTriggerSubjects`,
 *   `RuleTriggersInUse`, `SingleSiteRuleTriggerOrgScope` as the
 *   `RuleTriggerOrgScope` and `CarryOnRuleTriggerBootPolicy` as the
 *   `RuleTriggerBootPolicy`. Cloud's own initializer replaces the last two.
 * - Listens: `RuleTriggerRegistryInitiated` to `RegisterCoreRuleTriggers`,
 *   `RuleTriggerUsageChanged` to `ForgetRuleTriggersInUse`, and
 *   {@see \PHPNomad\Core\Events\Ready} to `SubscribeRuleTriggerDispatch`.
 *
 * - Routes (RB1B-18): `GET /rule-triggers/{id}/args/{key}/choices`
 *   ({@see Rest\GetRuleTriggerArgChoices}), on every build that loads the
 *   module.
 * - Routes (RB3-B6): `GET /rule-triggers/{id}/recent-matches`
 *   ({@see Rest\GetRuleTriggerRecentMatches}), beside the choices route.
 * - Binds `RegisteredRuleTriggerRecords` as the `RuleTriggerRecords` and
 *   `StoredRuleTriggerFacts` as the `RuleTriggerFacts`.
 * - Binds `StoredRuleTriggerActivityFacts` as the
 *   `RuleTriggerActivityFacts`, and lists `RegisterSaleRuleTriggers` and
 *   `RegisterActivityRuleTriggers` after the core handler.
 *
 * Subscribing fills the trigger registry, so it waits for `Ready`, which
 * every application raises once its initializers have loaded. Its place in
 * an application's list doesn't matter.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasControllers
{
    /** @return array<class-string, class-string|class-string[]> */
    public function getClassDefinitions(): array
    {
        return [
            RuleTriggerRegistryService::class => RuleTriggerStorageService::class,
            RuleTriggerConsumerRegistryService::class => RuleTriggerConsumerStorageService::class,
            RuleTriggerSubjects::class => RuleTriggerSubjects::class,
            RuleTriggersInUse::class => RuleTriggersInUse::class,
            SingleSiteRuleTriggerOrgScope::class => RuleTriggerOrgScope::class,
            CarryOnRuleTriggerBootPolicy::class => RuleTriggerBootPolicy::class,
            // RB1B-4 to RB1B-6: the settings check and the facts settings read.
            RuleTriggerArgs::class => RuleTriggerArgs::class,
            RegisteredRuleTriggerRecords::class => RuleTriggerRecords::class,
            StoredRuleTriggerFacts::class => RuleTriggerFacts::class,
            // What the sale and activity triggers read that their events don't carry.
            \Siren\RuleTriggers\Service\Services\StoredRuleTriggerActivityFacts::class => \Siren\RuleTriggers\Core\Interfaces\RuleTriggerActivityFacts::class,
        ];
    }

    /** @return array<class-string, class-string|class-string[]> */
    public function getListeners(): array
    {
        return [
            // The sale and activity handlers run after the core one, so their triggers follow the 13.
            RuleTriggerRegistryInitiated::class => [
                RegisterCoreRuleTriggers::class,
                \Siren\RuleTriggers\Service\Listeners\RegisterSaleRuleTriggers::class,
                \Siren\RuleTriggers\Service\Listeners\RegisterActivityRuleTriggers::class,
            ],
            RuleTriggerUsageChanged::class => [ForgetRuleTriggersInUse::class],
            Ready::class => [SubscribeRuleTriggerDispatch::class],
        ];
    }

    /** @return list<class-string> */
    public function getControllers(): array
    {
        return [Rest\GetRuleTriggerArgChoices::class, Rest\GetRuleTriggerRecentMatches::class];
    }
}
