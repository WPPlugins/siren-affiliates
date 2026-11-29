<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\RuleTriggers\Core\Models\ArgDefinition;

/**
 * The settings the sale, activity and membership triggers add to the ones in
 * {@see CoreRuleTriggerArgs}, by key. They match the same way: a missing or
 * null setting narrows nothing, a list setting matches when the event names
 * any of its ids, and every setting a rule has must match.
 *
 * | Key | Type | Label | Limits | Used by |
 * |---|---|---|---|---|
 * | `type` | `choice`, looked up, required | Engagement type | | engagement counted |
 * | `type` | `choice`, looked up, required | Metric type | | distributor metric counted |
 * | `groups` | `records`, `collaborator_group` | Collaborator groups | 1 to 50 ids | added to a group |
 * | `events` | `records`, `custom_event` | Custom events | 1 to 50 ids | a custom event |
 * | `sales` | `int` | Sales reach | 1 to 1000000 | milestone reached |
 * | `earnings` | `money` | Lifetime earnings reach | at least 1 | milestone reached |
 * | `form` | `records`, `form` | Form | 1 to 50 ids | approved, on Siren Cloud |
 * | `answer_tests` | `answer_tests` | Answer tests | up to 10 tests | approved, on Siren Cloud |
 *
 * `answer_tests` is a list of tests on an application's answers, each
 * `{question, comparison, value}` (Source 16397, "The exact shape of
 * `answer_tests`"). {@see self::COMPARISONS} says which comparisons exist
 * and what value each takes, which is all the shape check needs. Which
 * questions a form has, and which comparison fits which question, is the
 * declarer's own check.
 *
 * `type` has no fixed choices. The trigger that declares it answers them
 * ({@see \Siren\RuleTriggers\Core\Interfaces\ArgChoiceSource}) and checks a
 * saved value against them
 * ({@see \Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs}).
 */
final class SharedRuleTriggerArgs
{
    public const TYPE = 'type';
    public const GROUPS = 'groups';
    public const EVENTS = 'events';
    public const SALES = 'sales';
    public const EARNINGS = 'earnings';
    public const FORM = 'form';
    public const ANSWER_TESTS = 'answer_tests';

    /** The most tests one rule holds. */
    public const MAX_ANSWER_TESTS = 10;

    /** The most options one test lists. */
    public const MAX_TEST_OPTIONS = 20;

    /** A comparison that takes a number. */
    public const VALUE_NUMBER = 'number';
    /** A comparison that takes two numbers, the lower first. */
    public const VALUE_RANGE = 'range';
    /** A comparison that takes one option. */
    public const VALUE_OPTION = 'option';
    /** A comparison that takes a list of options. */
    public const VALUE_OPTIONS = 'options';
    /** A comparison that takes no value. */
    public const VALUE_NONE = 'none';

    /**
     * Every comparison an answer test can make, by id, and the value it
     * takes. The eight of Source 16397, with `between` and `is`, which the
     * build of the plan's answer tests added: a number between two others,
     * both included, and a single choice that is one option.
     *
     * @var array<string, string>
     */
    public const COMPARISONS = [
        'more_than' => self::VALUE_NUMBER,
        'at_least' => self::VALUE_NUMBER,
        'less_than' => self::VALUE_NUMBER,
        'at_most' => self::VALUE_NUMBER,
        'between' => self::VALUE_RANGE,
        'is' => self::VALUE_OPTION,
        'is_one_of' => self::VALUE_OPTIONS,
        'includes_any_of' => self::VALUE_OPTIONS,
        'is_checked' => self::VALUE_NONE,
        'is_not_checked' => self::VALUE_NONE,
    ];

    /**
     * The words a refusal and a log line use for each comparison, so
     * neither ever shows an id.
     *
     * @var array<string, string>
     */
    public const COMPARISON_LABELS = [
        'more_than' => 'is more than',
        'at_least' => 'is at least',
        'less_than' => 'is less than',
        'at_most' => 'is at most',
        'between' => 'is between',
        'is' => 'is',
        'is_one_of' => 'is one of',
        'includes_any_of' => 'includes any of',
        'is_checked' => 'is checked',
        'is_not_checked' => 'is not checked',
    ];

    public const RECORD_GROUP = 'collaborator_group';
    public const RECORD_CUSTOM_EVENT = 'custom_event';
    public const RECORD_FORM = 'form';

    public static function engagementType(): ArgDefinition
    {
        return new ArgDefinition(self::TYPE, ArgDefinition::TYPE_CHOICE, 'Engagement type', null, null, null, [], true);
    }

    public static function metricType(): ArgDefinition
    {
        return new ArgDefinition(self::TYPE, ArgDefinition::TYPE_CHOICE, 'Metric type', null, null, null, [], true);
    }

    public static function groups(): ArgDefinition
    {
        return new ArgDefinition(self::GROUPS, ArgDefinition::TYPE_RECORDS, 'Collaborator groups', 1, 50, null, [], false, self::RECORD_GROUP);
    }

    public static function events(): ArgDefinition
    {
        return new ArgDefinition(self::EVENTS, ArgDefinition::TYPE_RECORDS, 'Custom events', 1, 50, null, [], false, self::RECORD_CUSTOM_EVENT);
    }

    public static function sales(): ArgDefinition
    {
        return new ArgDefinition(self::SALES, ArgDefinition::TYPE_INT, 'Sales reach', 1, 1000000, null, [], false);
    }

    public static function earnings(): ArgDefinition
    {
        return new ArgDefinition(self::EARNINGS, ArgDefinition::TYPE_MONEY, 'Lifetime earnings reach', 1, null, null, [], false);
    }

    public static function answerTests(): ArgDefinition
    {
        return new ArgDefinition(self::ANSWER_TESTS, ArgDefinition::TYPE_ANSWER_TESTS, 'Answer tests', 0, self::MAX_ANSWER_TESTS, null, [], false);
    }

    public static function form(): ArgDefinition
    {
        return new ArgDefinition(self::FORM, ArgDefinition::TYPE_RECORDS, 'Forms', 1, 50, null, [], false, self::RECORD_FORM);
    }
}
