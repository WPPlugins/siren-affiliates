<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\RuleTriggers\Core\Interfaces\ArgChoiceSource;
use Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs;
use Siren\RuleTriggers\Core\Interfaces\HasArgDefinitions;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecords;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Models\ArgDefinition;
use Siren\Core\Support\ArrayShape;

/**
 * A trigger's settings, as every consumer checks and stores them: the
 * trigger's own definitions and those its extensions add, in one place.
 *
 * - {@see definitionsFor()}: the trigger's definitions, then each
 *   extension's ({@see RuleTriggerStorageService::argExtensionsFor()}) in
 *   registration order. An id this build doesn't register has none. Two
 *   definitions with one key throw {@see \LogicException} naming the trigger
 *   and the key, so a broken extension fails loudly rather than shadow a
 *   setting.
 * - {@see check()}: what is wrong with the settings a save asks for, by key,
 *   in the merchant's words. It runs {@see ArgValues::check()} over the
 *   definitions, then asks {@see RuleTriggerRecords} whether each `records`
 *   and `products` value names only the org's own records ("{label} names
 *   something this organization doesn't have."). A record type this build
 *   doesn't look up ({@see RuleTriggerRecords::supports()}) is refused with
 *   "{label} can't be chosen on this build.", and nothing is asked about it.
 *   A key no definition names
 *   is wrong, unless the rule already stores that key with the same value:
 *   a setting an extension on another build added is kept (Source 16397,
 *   "Settings another module adds"). For an id this build doesn't register,
 *   the settings must equal what the rule stores, or the one error, under
 *   the key `triggerArgs`, is "These settings can't be checked here, so
 *   they can't change.".
 * - {@see normalize()}: the settings as a rule stores them. Every defined key
 *   through {@see ArgValues::normalize()}, then every stored key no
 *   definition names, with its stored value, so saving a rule on a build
 *   without an extension never drops the extension's settings. For an id
 *   this build doesn't register, the stored settings as they are. Call it
 *   only on settings {@see check()} passed.
 *
 * - {@see choiceSourceFor()}: who answers a setting's choices. The trigger
 *   or extension that declares the key, when it implements
 *   {@see ArgChoiceSource}. Null when no definition has the key, or its
 *   declarer gives no choices.
 *
 * Three more rules of {@see check()}:
 *
 * - **A kept setting compares by value, not by PHP type.** A key no
 *   definition names is kept when the save sends back what the rule stores,
 *   and the same holds for the whole settings of an id this build doesn't
 *   register. "The same" means equal canonical values: a whole-number float
 *   equals its integer (`5.0` and `5`, since a browser sends back `5`), a
 *   list equals a list with equal items in the same order, and an object
 *   equals an object with equal values under the same keys in any order,
 *   numeric keys included, at every depth. A list never equals an object,
 *   `"5"` never equals `5`, `5.5` never equals `5`, `null` never equals `0`
 *   or `""`, and `true` never equals `1`. {@see normalize()} stores a kept
 *   key exactly as it was stored.
 * - **A declarer checks its own settings last.** After the shape check and
 *   the records check, each declarer (the trigger, then its extensions)
 *   that implements {@see \Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs}
 *   is asked {@see \Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs::checkArgs()}
 *   with the requested settings, unless a setting that declarer defines
 *   already has an error. Its errors are added under their keys, and an
 *   earlier error for a key is never replaced. So a declarer never checks a
 *   setting against a record the org doesn't own.
 * - **A looked-up choice needs a declarer that checks it.** A `choice` with
 *   no `choices` whose declarer doesn't implement
 *   {@see \Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs} is
 *   refused when a save gives it a value, "{label} can't be checked here,
 *   so it can't be set.", since nothing would hold the value to the
 *   choices on offer.
 *   Stub: values compare with `===`, and no declarer is asked.
 *
 * It names no consumer. Notifications and enrollers both save through it.
 */
class RuleTriggerArgs
{
    public function __construct(
        protected RuleTriggerStorageService $triggers,
        protected ArgValues $values,
        protected RuleTriggerRecords $records
    ) {
    }

    /**
     * @return list<ArgDefinition>
     * @throws \LogicException When two definitions share a key.
     */
    public function definitionsFor(string $triggerId): array
    {
        $trigger = $this->triggers->get($triggerId);

        if ($trigger === null) {
            return [];
        }

        $definitions = [];
        $seen = [];

        foreach ($this->declarers($triggerId, $trigger) as $declarer) {
            foreach ($declarer->getArgDefinitions() as $definition) {
                if (isset($seen[$definition->key])) {
                    throw new \LogicException(\esc_html(sprintf('Two settings of the "%s" rule trigger share the key "%s".', $triggerId, $definition->key)));
                }

                $seen[$definition->key] = true;
                $definitions[] = $definition;
            }
        }

        return $definitions;
    }

    /**
     * @param array<string, mixed> $requested The settings the save asks for.
     * @param array<string, mixed> $stored The settings the rule stores now, or none for a new rule.
     * @return array<string, string> What is wrong, by key. Empty when the settings fit.
     * @throws DatastoreErrorException When the org's records can't be read.
     */
    public function check(string $triggerId, array $requested, array $stored = []): array
    {
        if ($this->triggers->get($triggerId) === null) {
            return $this->same($requested, $stored) ? [] : ['triggerArgs' => "These settings can't be checked here, so they can't change."];
        }

        $definitions = $this->definitionsFor($triggerId);
        $defined = [];

        foreach ($definitions as $definition) {
            $defined[$definition->key] = true;
        }

        // A key nothing here defines is kept only while the save sends back what the rule already stores.
        $toCheck = array_filter(
            $requested,
            fn($value, $key): bool => isset($defined[$key]) || !array_key_exists($key, $stored) || !$this->equal($stored[$key], $value),
            ARRAY_FILTER_USE_BOTH
        );

        $errors = $this->values->check($definitions, $toCheck);

        foreach ($definitions as $definition) {
            $value = $toCheck[$definition->key] ?? null;

            if (isset($errors[$definition->key]) || $value === null || !in_array($definition->type, [ArgDefinition::TYPE_RECORDS, ArgDefinition::TYPE_PRODUCTS], true)) {
                continue;
            }

            $recordType = (string) $definition->recordType;

            if (!$this->records->supports($recordType)) {
                $errors[$definition->key] = sprintf("%s can't be chosen on this build.", $definition->label);
            } elseif ($this->records->unknown($recordType, array_values((array) $value)) !== []) {
                $errors[$definition->key] = sprintf("Something chosen in %s isn't in this organization.", $definition->label);
            }
        }

        $errors = $this->withDeclarerChecks($triggerId, $toCheck, $errors);

        return $errors;
    }

    /**
     * Adds what each declarer finds wrong with its own settings, and refuses
     * a looked-up choice whose declarer doesn't check it.
     *
     * @param array<string, mixed> $toCheck
     * @param array<string, string> $errors
     * @return array<string, string>
     * @throws DatastoreErrorException
     */
    protected function withDeclarerChecks(string $triggerId, array $toCheck, array $errors): array
    {
        $trigger = $this->triggers->get($triggerId);

        if ($trigger === null) {
            return $errors;
        }

        foreach ($this->declarers($triggerId, $trigger) as $declarer) {
            $keys = array_map(static fn(ArgDefinition $definition): string => $definition->key, $declarer->getArgDefinitions());
            $checks = $declarer instanceof ChecksRuleTriggerArgs;

            if (!$checks) {
                foreach ($declarer->getArgDefinitions() as $definition) {
                    if ($definition->type === ArgDefinition::TYPE_CHOICE && $definition->choices === [] && ($toCheck[$definition->key] ?? null) !== null && !isset($errors[$definition->key])) {
                        $errors[$definition->key] = sprintf("%s can't be checked here, so it can't be set.", $definition->label);
                    }
                }

                continue;
            }

            if (array_intersect_key($errors, array_flip($keys)) !== []) {
                continue;
            }

            foreach ($declarer->checkArgs($toCheck) as $key => $message) {
                if (!isset($errors[$key])) {
                    $errors[$key] = $message;
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $requested
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    public function normalize(string $triggerId, array $requested, array $stored = []): array
    {
        if ($this->triggers->get($triggerId) === null) {
            return $stored;
        }

        $definitions = $this->definitionsFor($triggerId);
        $normalized = $this->values->normalize($definitions, $requested);

        foreach ($stored as $key => $value) {
            if (!array_key_exists($key, $normalized)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    public function choiceSourceFor(string $triggerId, string $key): ?ArgChoiceSource
    {
        $trigger = $this->triggers->get($triggerId);

        if ($trigger === null) {
            return null;
        }

        foreach ($this->declarers($triggerId, $trigger) as $declarer) {
            foreach ($declarer->getArgDefinitions() as $definition) {
                if ($definition->key === $key) {
                    return $declarer instanceof ArgChoiceSource ? $declarer : null;
                }
            }
        }

        return null;
    }

    /**
     * The trigger, then its extensions in registration order.
     *
     * @return list<HasArgDefinitions>
     */
    protected function declarers(string $triggerId, HasArgDefinitions $trigger): array
    {
        return [$trigger, ...$this->triggers->argExtensionsFor($triggerId)];
    }

    /**
     * Whether two settings objects hold the same keys and values.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    protected function same(array $a, array $b): bool
    {
        return $this->equal($a, $b);
    }

    /**
     * Whether two settings hold the same canonical value.
     */
    protected function equal(mixed $a, mixed $b): bool
    {
        return $this->canonical($a) === $this->canonical($b);
    }

    /**
     * A value in a form that compares with `===`: a whole float as its
     * integer, a list item by item, and an object by key in any order, tagged
     * so a list never equals an object holding the same pairs.
     */
    protected function canonical(mixed $value): mixed
    {
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 9007199254740992.0) {
            return (int) $value;
        }

        if (!is_array($value)) {
            return $value;
        }

        if (ArrayShape::isList($value)) {
            return ['list', array_map(fn(mixed $item): mixed => $this->canonical($item), $value)];
        }

        ksort($value);

        return ['object', array_map(fn(mixed $item): mixed => $this->canonical($item), $value)];
    }
}
