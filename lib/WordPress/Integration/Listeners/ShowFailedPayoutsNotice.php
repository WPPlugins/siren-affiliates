<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;

/**
 * Tells site admins, on every admin screen, that automatic payouts failed
 * and were not sent, and links to the payouts that need attention.
 *
 * It shows only after {@see RememberFailedPayouts} noted a failure, and
 * then while any payout is still failed. Once every failed payout was
 * retried or paid another way, the note is cleared and the notice stops,
 * until the next failure.
 *
 * Siren Cloud emails the org's admins instead. See
 * {@see \Siren\Notifications\Core\Enums\NotificationTriggers::PAYOUT_FAILED}.
 *
 * @implements CanHandle<\Siren\WordPress\Core\Events\AdminReady>
 */
class ShowFailedPayoutsNotice implements CanHandle
{
    /** Where the notice links: Fulfillments, opened on Needs attention. */
    public const ROUTE = '/fulfillments?filter=attention';

    public function __construct(protected PayoutDatastore $payouts)
    {
    }

    public function handle(Event $event): void
    {
        if (get_option(RememberFailedPayouts::OPTION) === false) {
            return;
        }

        add_action('admin_notices', [$this, 'render']);
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $failed = $this->countFailed();

        if ($failed === null) {
            return;
        }

        if ($failed === 0) {
            delete_option(RememberFailedPayouts::OPTION);

            return;
        }

        $url = add_query_arg(
            ['page' => 'siren_fulfillments', 'route' => rawurlencode(self::ROUTE)],
            admin_url('admin.php')
        );

        printf(
            '<div class="notice notice-error"><p>%s</p><p><a href="%s">%s</a></p></div>',
            esc_html(sprintf(
                /* translators: %d: how many automatic payouts failed. */
                _n(
                    'Siren could not send %d automatic payout. Fix the cause, such as a payout key or a collaborator\'s payout account, then retry it.',
                    'Siren could not send %d automatic payouts. Fix the cause, such as a payout key or a collaborator\'s payout account, then retry them.',
                    $failed,
                    'siren-affiliates'
                ),
                $failed
            )),
            esc_url($url),
            esc_html__('Review payouts that need attention', 'siren-affiliates')
        );
    }

    /**
     * How many payouts are failed now, or null when they cannot be counted.
     */
    protected function countFailed(): ?int
    {
        try {
            return $this->payouts->countAndWhere([
                ['column' => 'status', 'operator' => '=', 'value' => 'failed'],
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
