<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\RuleTriggers\Core\Models\ArgDefinition;
use Siren\Core\Support\ArrayShape;

/**
 * Checks and tidies the arguments a merchant saved for a piece, against the
 * piece's own definitions ({@see ArgDefinition}).
 *
 * The rule service runs {@see check()} before it saves a timing or a
 * condition, so the dashboard, an API key and a recipe all meet the same
 * rules, and {@see normalize()} before it stores the values, so a stored
 * row always holds the types the piece expects.
 *
 * **A looked-up choice.** A `choice` definition with no `choices` takes any
 * string of 1 to 191 characters here, and {@see normalize()} keeps it as it
 * is. Whether it is one of the choices on offer is its declarer's check
 * ({@see \Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs}). Its
 * wrong-value message is "{label} must be chosen from its list.". A choice
 * with fixed `choices` must be one of them.
 *
 * **Answer tests.** An `answer_tests` value is a list of at most `max`
 * tests. Each is an object with exactly `question`, a question key (a
 * letter, then letters, numbers and underscores), `comparison`, one of
 * {@see SharedRuleTriggerArgs::COMPARISONS}, and `value` in the kind that
 * comparison takes: a finite number, two finite numbers with the lower
 * first, one option, a list of 1 to 20 distinct options, or no `value` key
 * at all. {@see normalize()} stores an empty list as null, since no tests
 * and no setting mean the same.
 *
 * A value is missing when its key is absent or its value is null. A missing
 * required value is wrong, and a missing optional value is fine. Numbers
 * must be real integers, so a string such as "30" is wrong, and so is a
 * boolean.
 */
final class ArgValues
{
    /**
     * What is wrong with the values, by argument key, in the merchant's
     * words, such as "Days must be a whole number from 1 to 3650.". Empty
     * when every value fits.
     *
     * A key the definitions don't name is wrong, so a typo never passes
     * silently. Its message names no consumer, since every consumer shares
     * this check: "There's no setting called tz.". A missing required value
     * is wrong. A missing optional value is fine.
     *
     * `records` and `products` values take the `ids` shape: a list of
     * distinct whole numbers above 0, with a count inside `min` and `max`.
     * Whether each id is one of the org's own records is
     * {@see RuleTriggerArgs::check()}'s question, not this class's.
     *
     * @param list<ArgDefinition> $definitions
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    public function check(array $definitions, array $values): array
    {
        $errors = [];
        $known = [];

        foreach ($definitions as $definition) {
            $known[$definition->key] = true;
            $value = $values[$definition->key] ?? null;

            if ($value === null) {
                if ($definition->required) {
                    $errors[$definition->key] = $this->wrong($definition);
                }

                continue;
            }

            if (!$this->fits($definition, $value)) {
                $errors[$definition->key] = $this->wrong($definition);
            }
        }

        foreach (array_keys($values) as $key) {
            if (!isset($known[$key])) {
                $errors[(string) $key] = sprintf("There's no setting called %s.", $key);
            }
        }

        return $errors;
    }

    /**
     * The values as they are stored: every defined key, in definition
     * order, cast to its type, with a missing optional value replaced by
     * its default. A currency is upper-cased, and `ids`, `records` and
     * `products` lists are sorted. Call it
     * only on values {@see check()} passed.
     *
     * @param list<ArgDefinition> $definitions
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public function normalize(array $definitions, array $values): array
    {
        $stored = [];

        foreach ($definitions as $definition) {
            $value = $values[$definition->key] ?? $definition->default;

            $stored[$definition->key] = match (true) {
                $value === null => null,
                $definition->type === ArgDefinition::TYPE_INT, $definition->type === ArgDefinition::TYPE_MONEY => (int) $value,
                $definition->type === ArgDefinition::TYPE_CURRENCY => strtoupper((string) $value),
                $definition->type === ArgDefinition::TYPE_IDS => $this->sortedIds((array) $value),
                $definition->type === ArgDefinition::TYPE_RECORDS, $definition->type === ArgDefinition::TYPE_PRODUCTS => $this->sortedIds((array) $value),
                $definition->type === ArgDefinition::TYPE_ANSWER_TESTS => $this->storedTests((array) $value),
                default => (string) $value,
            };
        }

        return $stored;
    }

    /**
     * Whether a value that is present suits its definition.
     */
    protected function fits(ArgDefinition $definition, mixed $value): bool
    {
        switch ($definition->type) {
            case ArgDefinition::TYPE_INT:
            case ArgDefinition::TYPE_MONEY:
                return is_int($value)
                    && ($definition->min === null || $value >= $definition->min)
                    && ($definition->max === null || $value <= $definition->max);
            case ArgDefinition::TYPE_CURRENCY:
                return is_string($value) && preg_match('/^[A-Za-z]{3}$/', $value) === 1;
            case ArgDefinition::TYPE_CHOICE:
                if ($definition->choices === []) {
                    return is_string($value) && $value !== '' && mb_strlen($value) <= 191;
                }

                return is_string($value) && array_key_exists($value, $definition->choices);
            case ArgDefinition::TYPE_IDS:
            case ArgDefinition::TYPE_RECORDS:
            case ArgDefinition::TYPE_PRODUCTS:
                return $this->idsFit($definition, $value);
            case ArgDefinition::TYPE_ANSWER_TESTS:
                return $this->testsFit($definition, $value);
            default:
                return false;
        }
    }

    /**
     * Whether the value is a list of answer tests in the shape the class
     * docblock gives.
     */
    protected function testsFit(ArgDefinition $definition, mixed $value): bool
    {
        if (!is_array($value) || ($value !== [] && array_keys($value) !== range(0, count($value) - 1))) {
            return false;
        }

        if ($definition->max !== null && count($value) > $definition->max) {
            return false;
        }

        foreach ($value as $test) {
            if (!$this->testFits($test)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether one answer test has the shape its comparison asks for.
     */
    protected function testFits(mixed $test): bool
    {
        if (!is_array($test) || !is_string($test['question'] ?? null) || preg_match('/^[a-z][a-z0-9_]{0,39}$/', $test['question']) !== 1) {
            return false;
        }

        $kind = SharedRuleTriggerArgs::COMPARISONS[$test['comparison'] ?? ''] ?? null;

        if (!is_string($test['comparison'] ?? null) || $kind === null) {
            return false;
        }

        $keys = array_keys($test);
        sort($keys);

        if ($kind === SharedRuleTriggerArgs::VALUE_NONE) {
            // An editor may send the empty value along.
            return $keys === ['comparison', 'question'] || ($keys === ['comparison', 'question', 'value'] && $test['value'] === null);
        }

        if ($keys !== ['comparison', 'question', 'value']) {
            return false;
        }

        $value = $test['value'];
        $number = static fn(mixed $n): bool => (is_int($n) || is_float($n)) && is_finite((float) $n);

        return match ($kind) {
            SharedRuleTriggerArgs::VALUE_NUMBER => $number($value),
            SharedRuleTriggerArgs::VALUE_RANGE => is_array($value) && array_keys($value) === [0, 1] && $number($value[0]) && $number($value[1]) && $value[0] <= $value[1],
            SharedRuleTriggerArgs::VALUE_OPTION => self::isOption($value),
            SharedRuleTriggerArgs::VALUE_OPTIONS => is_array($value)
                && $value !== []
                && array_keys($value) === range(0, count($value) - 1)
                && count($value) <= SharedRuleTriggerArgs::MAX_TEST_OPTIONS
                && count(array_filter($value, [self::class, 'isOption'])) === count($value),
        };
    }

    protected static function isOption(mixed $option): bool
    {
        return is_string($option) && $option !== '' && mb_strlen($option) <= 120;
    }

    /**
     * Answer tests as they are stored: each with its keys in one order and
     * an options list without repeats, or null for no tests.
     *
     * @param array<array-key, mixed> $tests
     * @return list<array<string, mixed>>|null
     */
    protected function storedTests(array $tests): ?array
    {
        $stored = [];

        foreach (array_values($tests) as $test) {
            $kept = ['question' => $test['question'], 'comparison' => $test['comparison']];

            $kind = SharedRuleTriggerArgs::COMPARISONS[$test['comparison']];

            if ($kind !== SharedRuleTriggerArgs::VALUE_NONE) {
                $kept['value'] = $kind === SharedRuleTriggerArgs::VALUE_OPTIONS
                    ? array_values(array_unique($test['value']))
                    : $test['value'];
            }

            $stored[] = $kept;
        }

        return $stored === [] ? null : $stored;
    }

    /**
     * Whether the value is a list of distinct whole numbers above 0, with a
     * count inside the definition's limits.
     */
    protected function idsFit(ArgDefinition $definition, mixed $value): bool
    {
        if (!is_array($value) || !ArrayShape::isList($value)) {
            return false;
        }

        $count = count($value);

        if ($count === 0 || ($definition->min !== null && $count < $definition->min) || ($definition->max !== null && $count > $definition->max)) {
            return false;
        }

        foreach ($value as $id) {
            if (!is_int($id) || $id < 1) {
                return false;
            }
        }

        return count(array_unique($value)) === $count;
    }

    /**
     * @param array<array-key, mixed> $ids
     * @return list<int>
     */
    protected function sortedIds(array $ids): array
    {
        $ids = array_map('intval', array_values($ids));
        sort($ids);

        return $ids;
    }

    /**
     * What is wrong with a value, in the merchant's words. A number with a
     * unit is named by its unit ("Days must be..."), since its label is the
     * phrase before its box, such as "For at least", and isn't a noun.
     */
    protected function wrong(ArgDefinition $definition): string
    {
        switch ($definition->type) {
            case ArgDefinition::TYPE_INT:
            case ArgDefinition::TYPE_MONEY:
                return sprintf('%s must be a whole number%s.', $this->unitNoun($definition) ?? $definition->label, $this->range($definition));
            case ArgDefinition::TYPE_CURRENCY:
                return sprintf('%s must be a three-letter currency code, such as USD.', $definition->label);
            case ArgDefinition::TYPE_CHOICE:
                if ($definition->choices === []) {
                    return sprintf('%s must be chosen from its list.', $definition->label);
                }

                return sprintf('%s must be one of: %s.', $definition->label, implode(', ', $definition->choices));
            case ArgDefinition::TYPE_ANSWER_TESTS:
                return sprintf('%s must be a list of at most %d tests, each naming a question, a comparison and the value that comparison takes.', $definition->label, (int) $definition->max);
            default:
                return sprintf('%s must be a list of %s, each a different whole number above 0.', $definition->label, $this->countWords($definition));
        }
    }

    /**
     * "Days" for a setting counted in days or days ago, or null for one with
     * no unit.
     */
    protected function unitNoun(ArgDefinition $definition): ?string
    {
        if ($definition->unit === null || $definition->unit === '') {
            return null;
        }

        return ucfirst(explode(' ', $definition->unit)[0]);
    }

    protected function range(ArgDefinition $definition): string
    {
        if ($definition->min !== null && $definition->max !== null) {
            return sprintf(' from %d to %d', $definition->min, $definition->max);
        }

        if ($definition->min !== null) {
            return sprintf(' of at least %d', $definition->min);
        }

        return $definition->max !== null ? sprintf(' of at most %d', $definition->max) : '';
    }

    protected function countWords(ArgDefinition $definition): string
    {
        $min = max(1, (int) $definition->min);

        if ($definition->max === null) {
            return sprintf('at least %d ids', $min);
        }

        return $min === $definition->max ? sprintf('%d ids', $min) : sprintf('%d to %d ids', $min, $definition->max);
    }
}
