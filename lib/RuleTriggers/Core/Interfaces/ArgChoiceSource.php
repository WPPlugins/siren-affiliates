<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * Gives the choices for a setting whose choices depend on another setting's
 * value, such as the questions of a chosen application form.
 *
 * RB1a declares the interface only. RB1b's choices route uses it.
 */
interface ArgChoiceSource
{
    /**
     * An `answer_tests` setting's choices are the questions it can test,
     * each `{question, label, type, comparisons, options?}` (Source 16397),
     * since a test needs more than a value and a label.
     *
     * @param array<string, mixed> $otherArgs The rule's other settings as the editor holds them now, checked against the org's records. Never a value for `$argKey` itself.
     * @return list<array{value: string, label: string, type?: string}|array{question: string, label: string, type: string, comparisons: list<string>, options?: list<string>}>
     */
    public function choicesFor(string $argKey, array $otherArgs): array;
}
