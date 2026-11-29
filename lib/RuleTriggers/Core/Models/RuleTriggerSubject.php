<?php

namespace Siren\RuleTriggers\Core\Models;

/**
 * Who a happening happened to, and the records it names, by ids.
 *
 * It holds ids, never records, so a consumer can store it in a job payload
 * and read every record fresh later. A trigger builds it from the event alone.
 */
final class RuleTriggerSubject
{
    public const RECORD_OBLIGATION = 'obligation';
    public const RECORD_PAYOUT = 'payout';
    public const RECORD_DISTRIBUTION = 'distribution';
    public const RECORD_CONNECTION = 'connection';
    /** The conversions an approval covers. Two approvals over the same rewards are still two happenings. */
    public const RECORD_CONVERSION = 'conversion';
    /** The payout methods a collaborator is asked to set up, by key, such as 'stripe'. */
    public const RECORD_PAYOUT_METHOD = 'payout_method';
    /** The condition set a person started or stopped matching, by id. */
    public const RECORD_CONDITION_SET = 'condition_set';
    /**
     * The spell a condition set happening belongs to, by its random key, so
     * two spells of one person in one set get two keys.
     */
    public const RECORD_CONDITION_SET_SPELL = 'condition_set_spell';
    /**
     * The happening id of an event that carries no time and no record of
     * its own (`applied`, `approved`, `declined`, `joined`), so two
     * happenings of one kind for one collaborator get two keys. One string id.
     */
    public const RECORD_HAPPENING = 'happening';
    /** The engagements an activity happening counted. */
    public const RECORD_ENGAGEMENT = 'engagement';
    /** The metric rows a distributor metric happening counted. */
    public const RECORD_METRIC = 'metric';
    /** The milestone a reward carried a collaborator across, as `sales:10` or `earnings:USD:100000`. One string id. */
    public const RECORD_MILESTONE = 'milestone';
    /** The org's own event type a custom event happening was sent to. */
    public const RECORD_CUSTOM_EVENT = 'custom_event';

    /** In {@see $extras}: the application form an approval came through. */
    public const EXTRA_FORM = 'form';
    /** In {@see $extras}: the programs that form adds an approved applicant to. */
    public const EXTRA_FORM_PROGRAMS = 'form_program';
    /** In {@see $extras}: the distributors that form adds an approved applicant to. */
    public const EXTRA_FORM_DISTRIBUTORS = 'form_distributor';
    /** In {@see $extras}: the collaborator groups that form adds an approved applicant to. */
    public const EXTRA_FORM_GROUPS = 'form_group';
    /** In {@see $extras}: the application an approval is about, so a consumer that acts later can name it again. */
    public const EXTRA_FORM_APPLICATION = 'form_application';

    /**
     * @param string $triggerId The id the trigger fired under. A variant id for a variant trigger.
     * @param array<string, mixed> $args The rule settings the subject was built under.
     * @param int|null $collaboratorId The collaborator, for a trigger that provides one.
     * @param int|null $customerId Siren's customer record, for a trigger that provides one.
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     * @param array<string, list<int|string>> $recordIds Records with no named field, by type (the `RECORD_` constants), in the order the event gave them. Ids are numbers, except a payout method's, which is its key, and a happening's, which is its random id.
     * @param \DateTimeImmutable|null $happenedAt The time the event itself carries, such as when a connection was checked. Never the clock's time, so an event delivered twice gives the same subject. Null when the event carries none.
     * @param array<string, list<int>> $extras What an argument extension knows about the happening, by the `EXTRA_` constants, such as the form an approval came through. It is left out of the dedupe key, so a build with the extension and one without agree on which happening it is.
     * @param \DateTimeImmutable|null $spellStartedAt For the condition set triggers only: when the person's spell in the set started, from the event. Null for every other trigger.
     * @param bool|null $initialMatch For the condition set triggers only: true when the happening comes from the set's first check after it was made or its conditions changed, so the person didn't change. Null for every other trigger.
     */
    public function __construct(
        public readonly string $triggerId,
        public readonly array $args = [],
        public readonly ?int $collaboratorId = null,
        public readonly ?int $customerId = null,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        public readonly ?int $propertyId = null,
        public readonly ?int $transactionId = null,
        public readonly ?int $opportunityId = null,
        public readonly array $recordIds = [],
        public readonly ?\DateTimeImmutable $happenedAt = null,
        public readonly RuleTriggerCause $cause = new RuleTriggerCause(),
        public readonly array $extras = [],
        public readonly ?\DateTimeImmutable $spellStartedAt = null,
        public readonly ?bool $initialMatch = null
    ) {
        if ($triggerId === '') {
            throw new \InvalidArgumentException('A rule trigger subject names its trigger.');
        }
    }

    /**
     * The ids of one record type, or an empty list.
     *
     * @return list<int|string>
     */
    public function getRecordIds(string $type): array
    {
        return $this->recordIds[$type] ?? [];
    }

    /**
     * The ids an extension added under one `EXTRA_` key, or an empty list.
     *
     * @return list<int>
     */
    public function getExtra(string $key): array
    {
        return $this->extras[$key] ?? [];
    }

    /**
     * The same subject with this cause, every other field kept, `extras`
     * and the condition set fields included. {@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects}
     * stamps the cause through it, so a field added here never drops on the
     * way to a consumer.
     */
    public function withCause(RuleTriggerCause $cause): self
    {
        return new self(
            triggerId: $this->triggerId,
            args: $this->args,
            collaboratorId: $this->collaboratorId,
            customerId: $this->customerId,
            programIds: $this->programIds,
            distributorIds: $this->distributorIds,
            groupIds: $this->groupIds,
            propertyId: $this->propertyId,
            transactionId: $this->transactionId,
            opportunityId: $this->opportunityId,
            recordIds: $this->recordIds,
            happenedAt: $this->happenedAt,
            cause: $cause,
            extras: $this->extras,
            spellStartedAt: $this->spellStartedAt,
            initialMatch: $this->initialMatch
        );
    }

    /**
     * The same subject under these settings, every other field kept,
     * `extras` and the condition set fields included.
     * {@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects::recheck()}
     * rebuilds a subject through it before it asks a trigger about changed
     * settings, so a trigger that rechecks reads the spell start, the
     * first-pass flag and what an extension added to the happening.
     *
     * @param array<string, mixed> $args
     */
    public function withArgs(array $args): self
    {
        return new self(
            triggerId: $this->triggerId,
            args: $args,
            collaboratorId: $this->collaboratorId,
            customerId: $this->customerId,
            programIds: $this->programIds,
            distributorIds: $this->distributorIds,
            groupIds: $this->groupIds,
            propertyId: $this->propertyId,
            transactionId: $this->transactionId,
            opportunityId: $this->opportunityId,
            recordIds: $this->recordIds,
            happenedAt: $this->happenedAt,
            cause: $this->cause,
            extras: $this->extras,
            spellStartedAt: $this->spellStartedAt,
            initialMatch: $this->initialMatch
        );
    }
}
