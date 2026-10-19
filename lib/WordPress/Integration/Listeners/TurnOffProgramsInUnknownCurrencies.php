<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Services\ProgramsInUnknownCurrencies;

/**
 * Turns off the programs that pay in a currency this edition doesn't have,
 * and tells the admin which ones and why, on every admin screen.
 *
 * Only an edition without custom currencies finds any, such as the free
 * plugin on a store that ran Essentials with a points program.
 *
 * @implements CanHandle<\Siren\WordPress\Core\Events\AdminReady>
 */
class TurnOffProgramsInUnknownCurrencies implements CanHandle
{
    public function __construct(
        protected ProgramsInUnknownCurrencies $programs,
    ) {
    }

    public function handle(Event $event): void
    {
        $this->programs->deactivate();
        add_action('admin_notices', [$this, 'render']);
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $programs = $this->programs->turnedOff();

        if ($programs === []) {
            return;
        }

        $names = implode(', ', array_map(
            fn(Program $program): string => sprintf('%s (%s)', (string) $program->getName(), $program->getUnits()),
            $programs
        ));

        printf(
            '<div class="notice notice-warning"><p>%s</p><p>%s</p></div>',
            esc_html(sprintf(
                /* translators: %s: the programs, each with its currency code. */
                __('These programs are turned off because they pay in a custom currency, which needs Siren Essentials: %s.', 'siren-affiliates'),
                $names
            )),
            esc_html__('Siren never pays a reward in another currency instead. Switch each program to your store\'s currency and turn it back on, or upgrade to Siren Essentials.', 'siren-affiliates')
        );
    }
}
