<?php

namespace Siren\Engagements\Core\Services;

use Siren\Engagements\Core\Interfaces\HasConfiguredTriggers;
use Siren\Engagements\Core\Models\ConfiguredTrigger;

/**
 * Turns a registry's strategies into the triggers a merchant picks from.
 *
 * A strategy with configured triggers stands for each of them, under their
 * own ids, and its own id is left out. Every other strategy is itself. The
 * engagement and metric registries both read through this.
 */
final class ConfiguredTriggers
{
    /**
     * The triggers to offer, as registry items: each strategy, or the
     * triggers it stands for.
     *
     * @param array<string, object> $strategies The registry's strategies by id.
     * @param bool $includeArchived Whether to offer archived triggers as well.
     * @return array<string, object>
     */
    public static function options(array $strategies, bool $includeArchived = false): array
    {
        $options = [];

        foreach ($strategies as $id => $strategy) {
            if (!$strategy instanceof HasConfiguredTriggers) {
                $options[$id] = $strategy;
                continue;
            }

            foreach (self::configured($strategy, $includeArchived) as $trigger) {
                $options[$trigger->getId()] = $trigger;
            }
        }

        return $options;
    }

    /**
     * The ids a program or distributor may name.
     *
     * @param array<string, object> $strategies The registry's strategies by id.
     * @param bool $includeArchived Whether archived triggers count.
     * @return list<string>
     */
    public static function keys(array $strategies, bool $includeArchived = false): array
    {
        return array_map('strval', array_keys(self::options($strategies, $includeArchived)));
    }

    /**
     * Every configured trigger in the registry, archived ones included.
     *
     * @param array<string, object> $strategies The registry's strategies by id.
     * @return array<string, ConfiguredTrigger>
     */
    public static function all(array $strategies): array
    {
        $triggers = [];

        foreach ($strategies as $strategy) {
            if ($strategy instanceof HasConfiguredTriggers) {
                foreach (self::configured($strategy, true) as $trigger) {
                    $triggers[$trigger->getId()] = $trigger;
                }
            }
        }

        return $triggers;
    }

    /**
     * @return list<ConfiguredTrigger>
     */
    protected static function configured(HasConfiguredTriggers $strategy, bool $includeArchived): array
    {
        return $strategy->getConfiguredTriggers($includeArchived);
    }
}
