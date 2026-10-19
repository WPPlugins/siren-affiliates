<?php

namespace Siren\Programs\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategy;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;
use Siren\Programs\Core\Models\Program;

/**
 * Single choke point for post-approval side effects on the program side.
 *
 * Listens to {@see ConversionApproved}. Resolves the conversion's program through its
 * engagement, looks up the actions bound to that program in the
 * `program_post_conversion_actions` junction, and dispatches each registered strategy.
 *
 * The dispatcher is the only path Siren admits for post-`ConversionApproved` side effects on
 * the program side: there is no slot-field-flag indirection or per-listener config flag the
 * strategy can hide behind. To do something after a conversion is approved, register a
 * {@see PostConversionActionStrategy} and bind it to a program via the junction. That
 * constrains extensions to a known contract instead of an arbitrary listener API.
 *
 * Empty registry, empty junction, or any lookup failure = no-op. Errors per-strategy are
 * logged and swallowed — one failing action must not block siblings on the same conversion.
 *
 * @implements CanHandle<ConversionApproved>
 */
class DispatchPostConversionActions implements CanHandle
{
    protected ProgramPostConversionActionDatastore $bindings;
    protected EngagementDatastore $engagements;
    protected ProgramDatastore $programs;
    protected PostConversionActionStrategyProvider $provider;
    protected LoggerStrategy $logger;

    public function __construct(
        ProgramPostConversionActionDatastore $bindings,
        EngagementDatastore $engagements,
        ProgramDatastore $programs,
        PostConversionActionStrategyProvider $provider,
        LoggerStrategy $logger
    ) {
        $this->bindings = $bindings;
        $this->engagements = $engagements;
        $this->programs = $programs;
        $this->provider = $provider;
        $this->logger = $logger;
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ConversionApproved) {
            return;
        }

        // Empty registry short-circuit. The provider lazily broadcasts the registry-initiated
        // event the first time we ask, so this also avoids initialising the registry on every
        // approval when no strategies are registered (e.g. Lite installs).
        if (empty($this->provider->getKeys())) {
            return;
        }

        $conversion = $event->getConversion();

        try {
            /** @var Engagement $engagement */
            $engagement = $this->engagements->find($conversion->getEngagementId());
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        try {
            /** @var Program $program */
            $program = $this->programs->find($engagement->getProgramId());
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        try {
            $actions = $this->bindings->getActionsForProgram($program->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        foreach ($actions as $action) {
            $strategy = $this->provider->get($action->getActionType());

            if (!$strategy instanceof PostConversionActionStrategy) {
                // Bound to a strategy that's not registered on this install (e.g. recipe was
                // authored against Essentials but Lite is running). Recipe import surfaces this
                // up front via MISSING_CAPABILITY; at runtime we just skip silently.
                continue;
            }

            try {
                $strategy->execute($conversion, $program);
            } catch (\Throwable $e) {
                // One action failing must not stop sibling actions from running. Log and move on.
                // logException() takes \Exception, so wrap \Error et al. before passing.
                $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            }
        }
    }
}
