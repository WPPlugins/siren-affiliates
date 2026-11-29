<?php

namespace Siren\RuleTriggers\Core\Models;

/**
 * One argument a piece takes, such as the number of days in "joined less
 * than 30 days ago": its key, its type, the label the editor shows, its
 * limits and its default.
 *
 * The editor builds one field per definition, and the server checks every
 * saved value against the same definitions ({@see \Siren\RuleTriggers\Core\Services\ArgValues}),
 * so the two can never disagree about what a piece accepts.
 *
 * Types:
 *
 * - `int`: a whole number between `min` and `max`, inclusive.
 * - `money`: an amount in minor units (cents), a whole number between `min` and `max`.
 * - `currency`: a three-letter ISO 4217 code in capitals.
 * - `choice`: one of `choices`, by key. A choice with no `choices` is a
 *   looked-up choice: its options depend on the org or on the rule's
 *   other settings, so the editor asks
 *   `GET /rule-triggers/{id}/args/{key}/choices`, and the trigger or
 *   extension that declares it checks the saved value
 *   ({@see \Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs}).
 * - `ids`: a list of record ids, each a whole number above 0, at least
 *   `min` and at most `max` of them, with no repeats. When the definition
 *   names a `recordType`, each id must also be one of the org's own records
 *   of that type, which the rule service checks when it saves.
 * - `records`: an `ids` list that always names the org's own records of
 *   `recordType` (`program`, `distributor`, `collaborator_group` or
 *   `property`). A `records` definition without a `recordType` can't be
 *   built ({@see \InvalidArgumentException}), so no records setting is ever
 *   stored unchecked. {@see \Siren\RuleTriggers\Core\Services\RuleTriggerArgs}
 *   checks the ids against the org.
 * - `products`: an `ids` list of Siren product ids (`recordType` is always
 *   `product`), picked with the products picker. A product merged since
 *   still counts as the product it was merged into.
 * - `answer_tests`: a list of at most `max` tests on a form's answers, each
 *   `{question, comparison, value}`, with the comparisons and values of
 *   {@see \Siren\RuleTriggers\Core\Services\SharedRuleTriggerArgs::COMPARISONS}.
 *   The editor asks `GET /rule-triggers/{id}/args/{key}/choices` for the
 *   questions it can test, and the declarer checks each test against them.
 *
 * {@see toArray()} carries `recordType`, so an editor knows which picker a
 * setting needs without a table of its own. A number setting can also name
 * its `unit`, such as `days`, which the editor writes beside the box, so the
 * label need not say it. `toArray()` carries `unit` only when one is set, so
 * a definition without one reads as before. Nothing in this class names a
 * consumer.
 */
final class ArgDefinition
{
    /** The kind of record the ids name, or null when they name none. */
    public readonly ?string $recordType;

    public const TYPE_INT = 'int';
    public const TYPE_MONEY = 'money';
    public const TYPE_CURRENCY = 'currency';
    public const TYPE_CHOICE = 'choice';
    public const TYPE_IDS = 'ids';
    public const TYPE_RECORDS = 'records';
    public const TYPE_PRODUCTS = 'products';
    public const TYPE_ANSWER_TESTS = 'answer_tests';

    /** The unit of a number setting that counts days. */
    public const UNIT_DAYS = 'days';

    /** The unit of a number setting that counts days back from now, as "More than [30] days ago" reads. */
    public const UNIT_DAYS_AGO = 'days ago';

    /** The record type every `products` setting names. */
    public const RECORD_PRODUCT = 'product';

    /**
     * @param string $key The key the value is stored under.
     * @param string $type One of the TYPE_ constants.
     * @param string $label What the editor calls the field, such as "Days".
     * @param int|null $min The smallest number, or the fewest ids. Null for no limit.
     * @param int|null $max The largest number, or the most ids. Null for no limit.
     * @param int|string|list<int>|null $default The value a new piece starts with, or null for none.
     * @param array<string, string> $choices For a choice, each key and its label, in the order the editor shows them.
     * @param bool $required Whether a value must be given. An optional value that is missing takes the default.
     * @param string|null $recordType For `ids` and `records`, the kind of record the ids name, such as `collaborator_group`. Null when they name none the org keeps. Required for `records`. Always `product` for `products`, whatever is passed.
     * @param string|null $unit What a number counts, such as `days`, written beside the field. Null for none.
     *
     * Contract (RB1B-1): a `records` definition with no record type throws
     * `\InvalidArgumentException` naming the key, so a picker never has to
     * guess what to list.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $label,
        public readonly ?int $min = null,
        public readonly ?int $max = null,
        public readonly int|string|array|null $default = null,
        public readonly array $choices = [],
        public readonly bool $required = true,
        ?string $recordType = null,
        public readonly ?string $unit = null
    ) {
        if ($type === self::TYPE_RECORDS && ($recordType === null || $recordType === '')) {
            throw new \InvalidArgumentException(\esc_html(sprintf('The "%s" setting is a records setting, so it must name a record type.', $key)));
        }

        $this->recordType = $type === self::TYPE_PRODUCTS ? self::RECORD_PRODUCT : $recordType;
    }

    /**
     * The definition as the editor reads it, `recordType` included (null when
     * the setting names no record), and `unit` only when one is set.
     *
     * @return array{key: string, type: string, label: string, min: int|null, max: int|null, default: int|string|list<int>|null, choices: list<array{key: string, label: string}>, required: bool, recordType: string|null, unit?: string}
     */
    public function toArray(): array
    {
        $definition = [
            'key' => $this->key,
            'type' => $this->type,
            'label' => $this->label,
            'min' => $this->min,
            'max' => $this->max,
            'default' => $this->default,
            'choices' => array_map(static fn(string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($this->choices), array_values($this->choices)),
            'required' => $this->required,
            'recordType' => $this->recordType,
        ];

        if ($this->unit !== null) {
            $definition['unit'] = $this->unit;
        }

        return $definition;
    }
}
