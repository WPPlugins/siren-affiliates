<?php

namespace Siren\WordPress\Integration\Opportunities\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Opportunities\Service\Services\CollaboratorReactivation;

/**
 * Once a day, through WordPress cron, starts the job that sets back the
 * opportunities the old sign-in rule set aside for collaborators, while it
 * is not done, has not stopped, and has stalled or never ran. So the job
 * does not hang on the upgrade that ships it, or on a lost task. A request
 * only checks the cron schedule, which WordPress loads anyway.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class ResumeCollaboratorReactivation implements CanHandle
{
    public const CRON_HOOK = 'siren_resume_collaborator_reactivation';

    /** The first check waits an hour, so the upgrade's own run goes first. */
    public const FIRST_DELAY_SECONDS = 3600;

    public function __construct(
        protected CollaboratorReactivation $reactivation,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!function_exists('add_action') || !function_exists('wp_next_scheduled') || !function_exists('wp_schedule_event')) {
            return;
        }

        add_action(self::CRON_HOOK, [$this, 'resume']);

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_DELAY_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    /** Cron callback. A failure is logged and the next day's check tries again. */
    public function resume(): void
    {
        try {
            $this->reactivation->resumeIfStalled();
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not check the job that sets back opportunities set aside at sign-in.', ['error' => get_class($e)]);
        }
    }
}
