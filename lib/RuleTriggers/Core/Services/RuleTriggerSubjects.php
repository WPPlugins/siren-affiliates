<?php

namespace Siren\RuleTriggers\Core\Services;

use Siren\RuleTriggers\Core\Interfaces\ExplainsRuleTriggerMisses;
use Siren\RuleTriggers\Core\Models\RuleTriggerMiss;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Interfaces\HasArgDefinitions;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;

/**
 * A trigger's subjects for one event under one rule's settings.
 *
 * Consumers call this, never {@see RuleTrigger::subjects()} directly, so the
 * extensions and the fail-closed rule apply in one place:
 * 0. Settings this build can't check match nothing (RB1B-7, KB 589 D9). A
 *    key with a non-null value that neither the trigger nor any extension
 *    registered for it defines (a setting a missing extension added) gives
 *    no subjects, asks neither the trigger nor any extension, and logs one
 *    warning, "This rule's trigger settings can't be checked on this build,
 *    so it matched nothing.", with `triggerId`, `ruleId` (null when the
 *    caller names no rule), `orgId` ({@see RuleTriggerOrgScope}) and `keys`
 *    (the unknown keys, sorted). A key whose value is null narrows nothing,
 *    so it never counts: {@see RuleTriggerArgs::normalize()} stores every
 *    defined key, null when unset, and a rule that never set the missing
 *    extension's settings still matches.
 * 1. The trigger's own subjects for the event and the full settings
 *    ({@see RuleTrigger::subjects()}), which ignore keys the trigger doesn't
 *    define.
 * 2. For each extension registered for the trigger's id ({@see RuleTrigger::getId()}),
 *    in registration order ({@see RuleTriggerStorageService::argExtensionsFor()}):
 *    when its {@see \Siren\RuleTriggers\Core\Interfaces\RuleTriggerArgExtension::matches()}
 *    is false, there are no subjects. Otherwise each subject becomes what its
 *    `enrich()` returns. An extension sees the event and the full settings.
 * 3. Each subject keeps the cause its trigger mapped from the event, with
 *    its type, consumer, rule and depth, such as an enroller's cause on a
 *    membership that ran out. Only a subject whose cause is
 *    {@see RuleTriggerCause::unknown()} (unknown at depth 0, the default, so
 *    the trigger mapped none) takes the cause it was handed, which is the
 *    dispatcher's: the event's own when it carries one, else unknown. Every
 *    other field is what the trigger and the extensions gave it.
 * 3a. A subject whose cause is then too deep
 *    ({@see RuleTriggerCause::isTooDeep()}) is dropped, with one warning per
 *    call, "A rule trigger event is deeper than the chain limit, so no
 *    consumer ran.", carrying `triggerId`, `depth`, `orgId`, and the cause's
 *    `consumerId` and `ruleId`, the dispatcher's words. The dispatcher only
 *    sees a cause the event carries, so this holds the cap for a cause a
 *    trigger maps. A consumer that raises events still checks
 *    {@see RuleTriggerCause::canCauseMore()} on each subject's cause before
 *    it acts.
 *
 * A trigger that gives no subjects asks no extension.
 *
 * What an extension adds reaches the consumer. A subject keeps its `extras`
 * ({@see RuleTriggerSubject::$extras}) through step 3, where its cause is
 * set, and through {@see recheck()}, where it is handed on with the current
 * settings as its `args`. The subject's own `withCause()` and `withArgs()`
 * each rebuild it, and each carries `extras` across with every other field.
 *
 * Built without the trigger registry (by hand, in a test), it applies no
 * extension and knows only the trigger's own settings, so a key the trigger
 * doesn't define still matches nothing. A missing registry never widens a
 * rule (N930, RuleTriggerSubjectsTest). Built without a logger or an org
 * scope, it still matches nothing for an unknown key and logs what it can.
 * The container always supplies all three.
 *
 * It catches nothing: a throw from the trigger, its facts or an extension
 * reaches the consumer, which isolates it per rule.
 *
 * {@see recheck()} answers whether a subject made earlier still matches a
 * rule's current settings, for a consumer that acts later (RB1B-7, N797):
 * 0. An unknown key in the current settings answers {@see RECHECK_NO_MATCH}
 *    with the same warning as `for()` step 0, asking nobody.
 * 1. The changed settings are the current keys with a non-null value that
 *    differs (`!==`, both as {@see RuleTriggerArgs::normalize()} stores them)
 *    from the value the subject was matched under. A key removed or set to
 *    null only widens the rule, so it isn't a change. No changed setting
 *    answers {@see RECHECK_MATCHES} and asks nobody.
 * 2. The changed settings are split by declarer: the trigger's own keys, then
 *    each extension's. Each declarer that implements
 *    {@see \Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings}
 *    is asked once with only its changed keys, and with the subject
 *    carrying the current settings as its `args`. A declarer that doesn't
 *    implement it, or that answers null, gives {@see RECHECK_CANNOT}. One
 *    that answers false gives {@see RECHECK_NO_MATCH}. Every declarer
 *    asked answering true gives {@see RECHECK_MATCHES}. A false answer
 *    wins over a null one, and the declarers after the first false aren't
 *    asked.
 * It logs nothing beyond step 0: the caller records why it didn't act. A
 * throw, such as a failed facts read, reaches the caller.
 *
 * The same check, with no matched settings, answers whether a subject a
 * caller builds itself matches a rule, such as Cloud's joined email standing
 * in for the approved-for-more email.
 */
class RuleTriggerSubjects
{
    /** The subject still matches the current settings. */
    public const RECHECK_MATCHES = 'matches';

    /** A changed setting no longer matches, or a setting this build can't check is set. */
    public const RECHECK_NO_MATCH = 'no_match';

    /** A changed setting can't be tested from a stored subject. */
    public const RECHECK_CANNOT = 'cannot_recheck';

    public function __construct(
        protected ?RuleTriggerStorageService $triggers = null,
        protected ?LoggerStrategy $logger = null,
        protected ?RuleTriggerOrgScope $org = null
    ) {
    }

    /**
     * @param array<string, mixed> $args
     * @param int|string|null $ruleId The consumer's rule the settings belong to, for the log.
     * @return list<RuleTriggerSubject>
     */
    public function for(RuleTrigger $trigger, Event $event, array $args, RuleTriggerCause $cause, int|string|null $ruleId = null): array
    {
        $extensions = $this->extensionsFor($trigger);

        if ($this->refusesUnknownKeys($trigger, $extensions, $args, $ruleId)) {
            return [];
        }

        $subjects = $trigger->subjects($event, $args);

        if ($subjects === []) {
            return [];
        }

        foreach ($extensions as $extension) {
            if (!$extension->matches($event, $args)) {
                return [];
            }

            $subjects = array_map(static fn(RuleTriggerSubject $subject): RuleTriggerSubject => $extension->enrich($subject, $event, $args), $subjects);
        }

        $kept = [];
        $warned = false;

        foreach ($subjects as $subject) {
            $own = $subject->cause;
            $subject = $subject->withCause(($own->type === RuleTriggerCause::UNKNOWN && $own->depth === 0) ? $cause : $own);

            if ($subject->cause->isTooDeep()) {
                if (!$warned) {
                    $warned = true;
                    $this->warn('A rule trigger event is deeper than the chain limit, so no consumer ran.', [
                        'triggerId' => $trigger::getId(),
                        'depth' => $subject->cause->depth,
                        'orgId' => $this->org?->currentOrgId(),
                        'consumerId' => $subject->cause->consumerId,
                        'ruleId' => $subject->cause->ruleId,
                    ]);
                }

                continue;
            }

            $kept[] = $subject;
        }

        return $kept;
    }

    /**
     * Why the happening didn't fit the settings, from the first extension
     * registered for the trigger that can say
     * ({@see ExplainsRuleTriggerMisses}) and has something to say, or null.
     * A consumer asks only after {@see for()} gave it nothing, to tell its
     * manager why. It reads no setting the extension doesn't own.
     *
     * @param array<string, mixed> $args
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a declarer can't read what the answer needs.
     */
    public function whyNot(RuleTrigger $trigger, Event $event, array $args): ?RuleTriggerMiss
    {
        foreach ($this->extensionsFor($trigger) as $extension) {
            if (!$extension instanceof ExplainsRuleTriggerMisses) {
                continue;
            }

            $miss = $extension->whyNot($event, $args);

            if ($miss !== null) {
                return $miss;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $matchedArgs The settings the subject was matched under, as stored. Empty for a subject never matched against settings.
     * @param array<string, mixed> $currentArgs The rule's settings now, as stored.
     * @param int|string|null $ruleId The consumer's rule, for the log.
     * @return string One of the `RECHECK_` constants.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When a declarer can't read a fact.
     */
    public function recheck(RuleTrigger $trigger, RuleTriggerSubject $subject, array $matchedArgs, array $currentArgs, int|string|null $ruleId = null): string
    {
        $extensions = $this->extensionsFor($trigger);

        if ($this->refusesUnknownKeys($trigger, $extensions, $currentArgs, $ruleId)) {
            return self::RECHECK_NO_MATCH;
        }

        $changed = [];
        foreach ($currentArgs as $key => $value) {
            if ($value !== null && (!array_key_exists($key, $matchedArgs) || $matchedArgs[$key] !== $value)) {
                $changed[$key] = $value;
            }
        }

        if ($changed === []) {
            return self::RECHECK_MATCHES;
        }

        $current = $subject->withArgs($currentArgs);
        $cannot = false;

        foreach ([$trigger, ...$extensions] as $declarer) {
            $mine = array_intersect_key($changed, array_flip($this->keysOf($declarer)));

            if ($mine === []) {
                continue;
            }

            $answer = $declarer instanceof RechecksRuleTriggerSettings ? $declarer->recheck($current, $mine) : null;

            if ($answer === false) {
                return self::RECHECK_NO_MATCH;
            }

            if ($answer === null) {
                $cannot = true;
            }
        }

        return $cannot ? self::RECHECK_CANNOT : self::RECHECK_MATCHES;
    }

    /** @return list<\Siren\RuleTriggers\Core\Interfaces\RuleTriggerArgExtension> */
    private function extensionsFor(RuleTrigger $trigger): array
    {
        return $this->triggers?->argExtensionsFor($trigger::getId()) ?? [];
    }

    /** @return list<string> */
    private function keysOf(HasArgDefinitions $declarer): array
    {
        return array_map(static fn($definition): string => $definition->key, $declarer->getArgDefinitions());
    }

    /**
     * Whether the settings hold a non-null value no declarer defines, which
     * means a setting this build can't check. Logs the one warning when so.
     *
     * @param list<\Siren\RuleTriggers\Core\Interfaces\RuleTriggerArgExtension> $extensions
     * @param array<string, mixed> $args
     */
    private function refusesUnknownKeys(RuleTrigger $trigger, array $extensions, array $args, int|string|null $ruleId): bool
    {
        $known = $this->keysOf($trigger);
        foreach ($extensions as $extension) {
            array_push($known, ...$this->keysOf($extension));
        }

        $unknown = [];
        foreach ($args as $key => $value) {
            if ($value !== null && !in_array((string) $key, $known, true)) {
                $unknown[] = (string) $key;
            }
        }

        if ($unknown === []) {
            return false;
        }

        sort($unknown);
        $this->warn("This rule's trigger settings can't be checked on this build, so it matched nothing.", [
            'triggerId' => $trigger::getId(),
            'ruleId' => $ruleId,
            'orgId' => $this->org?->currentOrgId(),
            'keys' => $unknown,
        ]);

        return true;
    }

    /** @param array<string, mixed> $context */
    private function warn(string $message, array $context): void
    {
        $this->logger?->warning($message, $context);
    }
}
