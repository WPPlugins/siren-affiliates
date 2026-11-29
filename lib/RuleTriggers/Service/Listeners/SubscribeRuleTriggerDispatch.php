<?php

namespace Siren\RuleTriggers\Service\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerBootPolicy;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerStorageService;
use Siren\RuleTriggers\Core\Traits\LogsThrowablesAtLevel;

/**
 * On {@see Ready}, attaches {@see DispatchRuleTriggers} at
 * {@see DispatchRuleTriggers::PRIORITY} to every event class some registered
 * trigger lists, once each. Every application raises `Ready` once its
 * initializers have loaded (Cloud after `boot()` loads them, WordPress on
 * `init`, the integration bootstrap after it loads), the same moment the
 * engagement, opportunity and metric trigger strategies subscribe on.
 *
 * - Each attached listener fetches the dispatcher from the container when an
 *   event fires, so nothing is built at boot.
 * - It attaches once per process. A later `Ready` attaches nothing more.
 * - When reading the event classes throws anything, `\Error` included (a
 *   trigger handler failed, so the registry stayed unfilled), it logs and
 *   attaches nothing: an `\Exception` through `logException()`, and any
 *   other throwable through the logger's method for the level with
 *   `exception` as its class, message, file and line, as the dispatcher logs
 *   ({@see LogsThrowablesAtLevel}). The context names the registry (`registry`). It
 *   doesn't count the attempt. Then it asks {@see RuleTriggerBootPolicy}. On
 *   WordPress it carries on, logs at error, and the next request's `Ready`
 *   tries again. In Siren Cloud it logs at critical, because only a critical
 *   line reaches a person there, and rethrows, so boot fails loudly, because
 *   `Ready` fires once per process and a worker would otherwise call no
 *   consumer until it ends. Supervisord restarts the worker, but after four
 *   starts that each fail inside a second it marks the program FATAL and
 *   stops trying, so a broken trigger can stop both worker lanes until a
 *   redeploy. The critical log is the signal.
 *
 * @implements CanHandle<Ready>
 */
final class SubscribeRuleTriggerDispatch implements CanHandle
{
    use LogsThrowablesAtLevel;

    private bool $attached = false;

    public function __construct(
        protected RuleTriggerStorageService $triggers,
        protected EventStrategy $events,
        protected InstanceProvider $container,
        protected RuleTriggerBootPolicy $policy,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if ($this->attached) {
            return;
        }

        try {
            $classes = $this->triggers->eventClasses();
        } catch (\Throwable $e) {
            $stopsBoot = $this->policy->failedSubscriptionStopsBoot();

            // Cloud's boot stops, and only a critical line reaches a person there, so that failure logs at critical.
            $this->logThrowable(
                $e,
                'The rule trigger dispatcher could not subscribe, because a trigger handler failed.',
                ['registry' => 'rule trigger'],
                $stopsBoot ? LoggerLevel::Critical : LoggerLevel::Error
            );

            if ($stopsBoot) {
                throw $e;
            }

            return;
        }

        // The dispatcher is fetched per event so boot builds none of its dependencies.
        // @phpstan-ignore phpnomad.di.serviceLocator
        $dispatch = fn(Event $happened) => $this->container->get(DispatchRuleTriggers::class)->handle($happened);

        foreach ($classes as $class) {
            $this->events->attach($class, $dispatch, DispatchRuleTriggers::PRIORITY);
        }

        $this->attached = true;
    }
}
