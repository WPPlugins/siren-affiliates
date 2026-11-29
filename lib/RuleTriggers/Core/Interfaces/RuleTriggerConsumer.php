<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;

/**
 * Something that owns rules started by rule triggers, such as notifications
 * or enrollers. Each consumer's module registers it through
 * {@see \Siren\RuleTriggers\Core\Events\RuleTriggerConsumerRegistryInitiated}.
 */
interface RuleTriggerConsumer
{
    /** A stable id for logs, such as `notifications`. */
    public static function getId(): string;

    /**
     * The trigger ids the consumer uses in the current org, usually those of
     * its enabled rules. The in-use set caches each consumer's ids per org,
     * and a consumer raises {@see \Siren\RuleTriggers\Core\Events\RuleTriggerUsageChanged}
     * whenever a rule save could change its answer.
     *
     * @return list<string>
     */
    public function triggerIdsInUse(): array;

    /**
     * Acts on one happening of one trigger, inline, after Siren's own
     * listeners on the event have run. The consumer reads its own rules and
     * asks {@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects} for each
     * rule's subjects.
     *
     * It can run more than once for one happening: a task that raised the
     * event may retry after another consumer threw, and an event can be
     * raised again. So it dedupes its own effects with a key it stores at
     * its own write, as notifications do with each email job's idempotency
     * key. It doesn't retry inline. Work that must survive a failure goes
     * into a durable task keyed at insert.
     *
     * The event's caller often runs inside a unit of work, such as the sale
     * webhook's, and the consumer runs inline in it. On Cloud a write that
     * fails fails the unit it ran in, even when the consumer caught the
     * error, and then the request that raised the event is undone and
     * answers with an error. So every consumer follows one rule. A write the
     * consumer can afford to lose runs in a nested
     * {@see \Siren\Core\Interfaces\UnitOfWork::run()}, so its failure
     * undoes that write alone and the consumer logs it and carries on, or it
     * waits for {@see \Siren\Core\Interfaces\UnitOfWork::afterCommit()}. A
     * failed write that reaches the unit unguarded fails the request that
     * raised the event, and a consumer writes that way only when losing the
     * request is what it wants.
     *
     * Test sales reach consumers too. The dispatcher doesn't filter them, so
     * each consumer decides what to do with one. Notifications and notices
     * send nothing for a test sale.
     *
     * @param string $triggerId The id the trigger fired under. A variant id for a variant trigger.
     */
    public function consume(RuleTrigger $trigger, string $triggerId, Event $event, RuleTriggerCause $cause): void;
}
