<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Utilities\Core\Models\AdminNotice;
use Siren\Utilities\Core\Models\AdminNoticeItem;
use Siren\Utilities\Core\Models\AdminNoticeLink;
use Siren\Utilities\Core\Services\AdminNoticeService;

/**
 * Prints Siren's admin notices on every admin screen, to administrators
 * only, and handles their Dismiss links.
 *
 * The notices come from {@see AdminNoticeService}, which Siren Cloud reads
 * through its REST route instead. A link inside a notice opens on the Siren
 * admin page its route names, so `/programs/12` opens on Programs.
 *
 * @implements CanHandle<\Siren\WordPress\Core\Events\AdminReady>
 */
class ShowAdminNotices implements CanHandle
{
    public const DISMISS_ACTION = 'siren_dismiss_admin_notice';

    public function __construct(
        protected AdminNoticeService $notices,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        add_action('admin_notices', [$this, 'render']);
        add_action('admin_post_' . self::DISMISS_ACTION, [$this, 'dismiss']);
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        foreach ($this->notices->collect() as $notice) {
            echo $this->noticeHtml($notice); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped where it is built.
        }
    }

    /**
     * Dismisses a notice or one of its items, then returns to the screen the
     * admin was on.
     */
    public function dismiss(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'siren-affiliates'), 403);
        }

        $notice = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
        $item = isset($_GET['item']) ? sanitize_text_field(wp_unslash($_GET['item'])) : '';

        check_admin_referer(self::DISMISS_ACTION . '|' . $notice . '|' . $item);

        try {
            $this->notices->dismiss($notice, $item === '' ? null : $item);
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }

        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    protected function noticeHtml(AdminNotice $notice): string
    {
        $html = '<div class="notice notice-warning siren-admin-notice" data-siren-notice="' . esc_attr($notice->id) . '">';
        $html .= '<p><strong>' . esc_html($notice->title) . '</strong></p>';

        foreach ($notice->paragraphs as $paragraph) {
            $html .= '<p>' . esc_html($paragraph) . '</p>';
        }

        $html .= '<ul style="list-style:disc;padding-left:1.5em">';

        foreach ($notice->items as $item) {
            $html .= '<li>' . $this->itemHtml($notice, $item) . '</li>';
        }

        $html .= '</ul>';

        if ($notice->dismissal === AdminNotice::DISMISS_NOTICE) {
            $html .= '<p><a class="button" href="' . esc_url($this->dismissUrl($notice->id, '')) . '">' . esc_html__('Dismiss', 'siren-affiliates') . '</a></p>';
        }

        return $html . '</div>';
    }

    protected function itemHtml(AdminNotice $notice, AdminNoticeItem $item): string
    {
        $parts = [esc_html($item->text)];

        foreach ($item->links as $link) {
            $parts[] = '<a href="' . esc_url($this->adminUrlFor($link)) . '">' . esc_html($link->label) . '</a>';
        }

        if ($notice->dismissal === AdminNotice::DISMISS_ITEM) {
            $parts[] = '<a href="' . esc_url($this->dismissUrl($notice->id, $item->key)) . '">' . esc_html__('Dismiss', 'siren-affiliates') . '</a>';
        }

        return implode(' ', $parts);
    }

    /**
     * The Siren admin page for an app route: `/programs/12` opens on the
     * Programs page with that route.
     */
    protected function adminUrlFor(AdminNoticeLink $link): string
    {
        $section = explode('/', trim($link->path, '/'))[0];

        return add_query_arg(
            ['page' => 'siren_' . sanitize_key($section), 'route' => rawurlencode($link->path)],
            admin_url('admin.php')
        );
    }

    protected function dismissUrl(string $noticeId, string $itemKey): string
    {
        return wp_nonce_url(
            add_query_arg(
                ['action' => self::DISMISS_ACTION, 'notice' => $noticeId, 'item' => $itemKey],
                admin_url('admin-post.php')
            ),
            self::DISMISS_ACTION . '|' . $noticeId . '|' . $itemKey
        );
    }
}
