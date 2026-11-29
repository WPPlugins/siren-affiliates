<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;

/**
 * Something that happened to someone, with settings that narrow which
 * happenings count.
 *
 * Consumers own rules and decide what to do about a happening. The trigger
 * knows nothing about them. With no settings a trigger reads nothing: every
 * subject is built from the event alone, so it costs nothing to ask.
 *
 * @see docs/architecture/rule-triggers.md
 */
interface RuleTrigger extends HasArgDefinitions
{
    /** The id a stored rule names the trigger by, such as `reward_earned`. */
    public static function getId(): string;

    /** The trigger's label, such as "Reward earned". */
    public function getName(): string;

    /**
     * When the trigger fires, in plain words for an admin. It names no
     * consumer: no email, notification, notice, message or enroller, since
     * every consumer's picker shows it.
     */
    public function getDescription(): string;

    /** The heading the trigger sits under in a picker, such as "Rewards". */
    public function getGroup(): string;

    /**
     * The exact event classes the trigger listens to. Dispatch matches the
     * event's own class, never a parent or an interface.
     *
     * @return list<class-string<Event>>
     */
    public function getTriggeringEvents(): array;

    /**
     * Who the event happened to, under one rule's settings.
     *
     * An event the trigger doesn't list gives none. A batch event gives one
     * subject per person. Settings that don't match give none. Settings this
     * trigger doesn't define, such as an extension's, are left alone here:
     * {@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects} applies
     * the extensions. A setting that is missing or null narrows nothing.
     * Settings on one trigger all have to match, and a list setting matches
     * when any of its ids does.
     *
     * A trigger reads nothing for a rule with no settings. A setting whose
     * fact the event doesn't carry, such as the programs behind a reward, is
     * read through {@see \Siren\RuleTriggers\Core\Interfaces\RuleTriggerFacts},
     * only when the rule has it. Such a read can throw
     * {@see \PHPNomad\Datastore\Exceptions\DatastoreErrorException}, and the
     * consumer then treats that rule as not matched for the happening.
     *
     * @param array<string, mixed> $args The rule's stored settings, already checked.
     * @return list<RuleTriggerSubject>
     */
    public function subjects(Event $event, array $args): array;

    /**
     * Stable for one happening and one subject, so a redelivered event does
     * nothing twice. It never changes across releases for the same happening.
     *
     * It is the sha1 of the JSON of, in this order: the subject's trigger id, the event's class,
     * the subject's collaborator, customer, program, distributor, group,
     * property, transaction and opportunity ids, its `recordIds` sorted by
     * type (the ids in each type keep the event's order), and its
     * `happenedAt` in ATOM format or null. Sorting the types means the order a
     * trigger fills them in never changes a key. Two equal events built separately
     * give the same key. The rule's args are left out, so editing a rule
     * between two deliveries doesn't change the key.
     *
     * Every fact that sets one happening apart from another goes in the
     * subject, so no core trigger overrides this formula: `payout_setup` puts
     * the asked payout methods in `recordIds`, and `reward_approved` every
     * conversion the approval action approved, since each conversion is
     * announced once ever and so tells two approvals over the same rewards
     * apart. A trigger an extension adds may define its own
     * key, and says so in its docblock.
     *
     * `applied`, `approved`, `declined` and `joined` events carry no time and
     * no record of their own, so each carries a happening id
     * ({@see \Siren\Collaborators\Core\Events\CollaboratorJoined::$happeningId}),
     * which the subject holds under {@see RuleTriggerSubject::RECORD_HAPPENING}.
     * Two joins of one collaborator into the same programs, or an approval,
     * removal and approval again, get two keys, and a redelivered event
     * object keeps its one.

     * Notifications don't use it. They keep each notification trigger's own
     * key, which email jobs already store.
     *
     * @param array<string, mixed> $args
     */
    public function getDedupeKey(Event $event, RuleTriggerSubject $subject, array $args): string;
}
