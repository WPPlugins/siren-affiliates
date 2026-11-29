<?php

namespace Siren\RuleTriggers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\CarriesRuleTriggerCause;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumer;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerConsumerStorageService;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerOrgScope;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;
use Siren\RuleTriggers\Core\Services\RuleTriggersInUse;
use Siren\RuleTriggers\Core\Traits\LogsThrowablesAtLevel;

/**
 * Hands one event to every consumer that uses a trigger listening to the
 * event's exact class.
 *
 * {@see SubscribeRuleTriggerDispatch} attaches it at priority {@see PRIORITY}
 * to every class in {@see RuleTriggerStorageService::eventClasses()}, so it
 * runs after Siren's own listeners, which attach at the default 10.
 *
 * 1. The triggers listening to the event's class, in registration order.
 * 2. A trigger no consumer uses in this org is skipped
 *    ({@see RuleTriggersInUse}).
 * 3. Each consumer that uses it gets {@see RuleTriggerConsumer::consume()},
 *    in registration order, with the event's own cause when it carries one
 *    ({@see \Siren\RuleTriggers\Core\Interfaces\CarriesRuleTriggerCause}),
 *    and {@see RuleTriggerCause::unknown()} otherwise. The cause is read once
 *    per event, and every consumer gets the same one. It only fills in: a
 *    cause a trigger maps onto its subjects from the event survives it
 *    ({@see \Siren\RuleTriggers\Core\Services\RuleTriggerSubjects::for()}
 *    step 3).
 *    A cause deeper than {@see RuleTriggerCause::MAX_DEPTH}
 *    ({@see RuleTriggerCause::isTooDeep()}) reaches no consumer: the event is
 *    refused once, before any consumer runs, with one warning,
 *    "A rule trigger event is deeper than the chain limit, so no consumer
 *    ran.", carrying `eventClass`, `depth`, `orgId`, and the cause's
 *    `consumerId` and `ruleId`. Nothing is thrown, since the refusal is the
 *    designed outcome. So the cap holds even for a consumer that forgets its
 *    own check. Consumers may keep theirs (RB1B-11, N666).
 * 4. A consumer that throws anything, `\Error` included, is logged at error
 *    with `triggerId`, `consumerId`, `eventClass`, `orgId` and the exception
 *    (`logException()` with `LoggerLevel::Error` for an `\Exception`, since
 *    production's default level is critical, and for any other throwable
 *    `error()` with `exception` as its class and message), and the next
 *    consumer still runs. Once every consumer has run, the first throw is
 *    rethrown when one of Siren's own triggers ({@see CoreRuleTriggerIds})
 *    listens to the event, so that event's caller sees a failure as it does
 *    today. The rethrow promises no redelivery: most announcers record the
 *    moment before they broadcast, so a retried task doesn't raise the event
 *    again. An event only newer triggers listen to, such as a sale or an
 *    engagement being recorded, never failed for a consumer before, so a
 *    consumer's failure there is logged and not rethrown, and the sale or
 *    engagement that raised it stays saved.
 * 5. Anything thrown outside a consumer, `\Error` included (reading the
 *    org, the trigger registry, the consumer registry or the in-use set), is
 *    logged once at error the same way with `eventClass` and the exception,
 *    and rethrown. No consumer after it runs.
 *
 * @implements CanHandle<Event>
 */
class DispatchRuleTriggers implements CanHandle
{
    use LogsThrowablesAtLevel;

    /** After Siren's own listeners, which attach at the default 10. */
    public const PRIORITY = 100;

    public function __construct(
        protected RuleTriggerStorageService $triggers,
        protected RuleTriggerConsumerStorageService $consumers,
        protected RuleTriggersInUse $inUse,
        protected RuleTriggerOrgScope $org,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        $eventClass = $event::class;
        $first = null;
        $coreListens = false;

        try {
            $triggers = $this->triggers->listeningTo($eventClass);

            foreach ($triggers as $trigger) {
                $coreListens = $coreListens || in_array($trigger::getId(), CoreRuleTriggerIds::getValues(), true);
            }

            if ($triggers !== []) {
                $orgId = $this->org->currentOrgId();
                $cause = $event instanceof CarriesRuleTriggerCause ? $event->getRuleTriggerCause() : RuleTriggerCause::unknown();

                if ($cause->isTooDeep()) {
                    $this->logger->warning('A rule trigger event is deeper than the chain limit, so no consumer ran.', [
                        'eventClass' => $eventClass,
                        'depth' => $cause->depth,
                        'orgId' => $orgId,
                        'consumerId' => $cause->consumerId,
                        'ruleId' => $cause->ruleId,
                    ]);

                    return;
                }

                $consumers = $this->consumers->getAll();

                foreach ($triggers as $trigger) {
                    $triggerId = $trigger::getId();

                    if (!$this->inUse->uses($triggerId)) {
                        continue;
                    }

                    foreach ($consumers as $consumer) {
                        if (!$this->inUse->consumerUses($consumer::getId(), $triggerId)) {
                            continue;
                        }

                        try {
                            $consumer->consume($trigger, $triggerId, $event, $cause);
                        } catch (\Throwable $e) {
                            $first ??= $e;
                            $this->logThrowable($e, 'A rule trigger consumer failed.', [
                                'triggerId' => $triggerId,
                                'consumerId' => $consumer::getId(),
                                'eventClass' => $eventClass,
                                'orgId' => $orgId,
                            ]);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logThrowable($e, 'Rule triggers could not be dispatched.', ['eventClass' => $eventClass]);

            throw $e;
        }

        if ($first !== null && $coreListens) {
            throw $first;
        }
    }
}
