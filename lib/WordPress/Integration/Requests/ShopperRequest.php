<?php

namespace Siren\WordPress\Integration\Requests;

/**
 * Whether the current request is a shopper's own, on the store's front end.
 *
 * Only such a request carries the shopper's referral cookie and tracking
 * header. A request from the admin screens, from store staff through AJAX or
 * the REST API, from cron, from WP-CLI, or from Action Scheduler carries the
 * browser of whoever made it, or none, so it is never read as the shopper's.
 * A shopper's own AJAX request, such as applying a coupon, is theirs.
 *
 * Action Scheduler needs its own check. Its async runner is an admin-ajax
 * request WordPress makes to itself with the cookies of the page view that
 * started it, so a queued task can run with an unrelated shopper's cookie.
 * Once WordPress has fired the runner's AJAX hook, the request is the
 * runner's, and every queued action it runs runs inside that hook.
 *
 * Every edition ships this class. The connector's
 * {@see \Siren\WordPress\Connect\Forwarding\ShopperRequest} is the same rule.
 */
class ShopperRequest
{
    /**
     * Staff can do these. Shoppers cannot: WordPress editors, WooCommerce
     * shop managers, Easy Digital Downloads shop workers and LifterLMS managers.
     */
    public const STAFF_CAPABILITIES = ['edit_others_posts', 'edit_shop_orders', 'edit_shop_payments', 'manage_lifterlms'];

    /** The AJAX action of Action Scheduler's async queue runner. */
    public const ASYNC_RUNNER_ACTION = 'as_async_request_queue_runner';

    /** Fires before Action Scheduler runs each queued action, in every runner. */
    public const ACTION_SCHEDULER_EXECUTE = 'action_scheduler_before_execute';

    public function isShopperRequest(): bool
    {
        if ($this->isCli() || wp_doing_cron() || $this->isActionSchedulerRun()) {
            return false;
        }

        if (is_admin() && !wp_doing_ajax()) {
            return false;
        }

        foreach (self::STAFF_CAPABILITIES as $capability) {
            if (current_user_can($capability)) {
                return false;
            }
        }

        return true;
    }

    protected function isCli(): bool
    {
        return defined('WP_CLI') && WP_CLI;
    }

    protected function isActionSchedulerRun(): bool
    {
        if (did_action(self::ACTION_SCHEDULER_EXECUTE) > 0) {
            return true;
        }

        // WordPress has dispatched the runner's own AJAX hook, signed in or
        // not, so this request is the runner's. The hook is read rather than
        // the request's input: the runner runs every queued action inside it.
        return wp_doing_ajax()
            && (did_action('wp_ajax_' . self::ASYNC_RUNNER_ACTION) > 0 || did_action('wp_ajax_nopriv_' . self::ASYNC_RUNNER_ACTION) > 0);
    }
}
