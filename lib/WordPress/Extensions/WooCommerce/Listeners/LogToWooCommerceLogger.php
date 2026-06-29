<?php

namespace Siren\WordPress\Extensions\WooCommerce\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Writes ItemLogged events to the WooCommerce logger so support issues show up
 * in the standard Woo log viewer on WordPress installs.
 *
 * @implements CanHandle<ItemLogged>
 */
class LogToWooCommerceLogger implements CanHandle
{
    protected const SEVERITY_LEVELS = [
        ItemLogged::DEBUG => 'debug',
        ItemLogged::INFO => 'info',
        ItemLogged::NOTICE => 'notice',
        ItemLogged::WARNING => 'warning',
        ItemLogged::ERROR => 'error',
        ItemLogged::CRITICAL => 'critical',
        ItemLogged::ALERT => 'alert',
        ItemLogged::EMERGENCY => 'emergency',
    ];

    public function handle(Event $event): void
    {
        if (!$event instanceof ItemLogged || !function_exists('wc_get_logger')) {
            return;
        }

        $message = $event->getMessage();
        $context = $event->getContext();

        if (!empty($context)) {
            $message .= ' ' . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        wc_get_logger()->log(
            self::SEVERITY_LEVELS[$event->getSeverity()] ?? 'debug',
            $message,
            ['source' => 'siren']
        );
    }
}
