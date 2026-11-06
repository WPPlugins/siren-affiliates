<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Opportunities\Service\Services\OpportunityPruningDispatcher;
use Throwable;

/** @implements CanHandle<\PHPNomad\Core\Events\Ready> */
class ScheduleOpportunityPruning implements CanHandle
{
    public const CRON_HOOK = 'siren_prune_opportunities';
    public const FIRST_DELAY_SECONDS = 3600;

    public function __construct(protected OpportunityPruningDispatcher $dispatcher, protected LoggerStrategy $logger) {}

    public function handle(Event $event): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + self::FIRST_DELAY_SECONDS, 'daily', self::CRON_HOOK);
        }
        add_action(self::CRON_HOOK, [$this, 'prune']);
    }

    public function prune(): void
    {
        try {
            $this->dispatcher->dispatch();
        } catch (Throwable $e) {
            $this->logger->error('Siren could not queue opportunity pruning: ' . $e->getMessage());
        }
    }
}
