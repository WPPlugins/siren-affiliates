<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Core\Exceptions\CustomerDataRequestFailedException;
use Siren\Customers\Core\Interfaces\CustomerDataRequests;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerReference;
use Siren\WordPress\Integration\Privacy\CustomerPrivacyPolicyText;
use WP_Error;

/**
 * Adds Siren to WordPress's privacy tools: the personal data exporter and
 * eraser under Tools, and suggested text in the privacy policy guide.
 *
 * WordPress names the shopper by email address. Siren never keeps a
 * shopper's email. It finds the site's account with that address, and the
 * customer records that hold the address's keyed hash, which reaches a guest
 * with no account too.
 *
 * On a standalone store the records are in this site's database. On a site
 * connected to Siren Cloud, {@see CustomerDataRequests} asks Cloud, which
 * holds them, so erasing here erases there.
 *
 * WordPress checks who may export and erase before it calls either tool.
 *
 * @see https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/
 * @see https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-eraser-to-your-plugin/
 * @implements CanHandle<Event>
 */
class RegisterCustomerPrivacyTools implements CanHandle
{
    /** The key WordPress lists Siren's exporter and eraser under. */
    public const TOOL_ID = 'siren';

    /** The identifier type of one of this site's WordPress users. */
    public const USER_TYPE = 'user';

    public function __construct(
        protected CustomerDataRequests $requests,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        add_filter('wp_privacy_personal_data_exporters', [$this, 'registerExporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'registerEraser']);
        add_action('admin_init', [$this, 'addPrivacyPolicyContent']);
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public function registerExporter($exporters)
    {
        if (!is_array($exporters)) {
            return $exporters;
        }

        $exporters[self::TOOL_ID] = [
            'exporter_friendly_name' => __('Siren referral program', 'siren-affiliates'),
            'callback' => [$this, 'export'],
        ];

        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public function registerEraser($erasers)
    {
        if (!is_array($erasers)) {
            return $erasers;
        }

        $erasers[self::TOOL_ID] = [
            'eraser_friendly_name' => __('Siren referral program', 'siren-affiliates'),
            'callback' => [$this, 'erase'],
        ];

        return $erasers;
    }

    public function addPrivacyPolicyContent(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        wp_add_privacy_policy_content(
            CustomerPrivacyPolicyText::POLICY_NAME,
            wp_kses_post(CustomerPrivacyPolicyText::html($this->requests->storage()))
        );
    }

    /**
     * WordPress's exporter callback. Siren answers in one page.
     *
     * @param mixed $emailAddress
     * @param mixed $page
     * @return array{data: list<array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}>, done: bool}|WP_Error
     */
    public function export($emailAddress, $page = 1): array|WP_Error
    {
        $email = $this->emailOf($emailAddress);

        if ($email === null) {
            return ['data' => [], 'done' => true];
        }

        try {
            $items = $this->requests->export($this->referencesFor($email), [], $email);
        } catch (CustomerDataRequestFailedException $e) {
            $this->logger->warning('A customer data export from WordPress\'s privacy tools could not finish.');

            // WordPress's privacy tools put an exporter's error message into
            // the page as HTML, so it goes escaped.
            return new WP_Error('siren_customer_data_export_failed', esc_html($e->getMessage()));
        }

        return [
            'data' => array_map(static fn(CustomerDataItem $item): array => [
                'group_id' => $item->getGroupId(),
                'group_label' => $item->getGroupLabel(),
                'item_id' => $item->getItemId(),
                'data' => array_map(
                    static fn(string $name, string $value): array => ['name' => $name, 'value' => $value],
                    array_keys($item->getFields()),
                    array_values($item->getFields())
                ),
            ], $items),
            'done' => true,
        ];
    }

    /**
     * WordPress's eraser callback. Siren answers in one page.
     *
     * @param mixed $emailAddress
     * @param mixed $page
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase($emailAddress, $page = 1): array
    {
        $email = $this->emailOf($emailAddress);

        if ($email === null) {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }

        try {
            $report = $this->requests->erase($this->referencesFor($email), [], $email);
        } catch (CustomerDataRequestFailedException $e) {
            $this->logger->warning('A customer data erasure from WordPress\'s privacy tools could not finish.');

            return ['items_removed' => false, 'items_retained' => true, 'messages' => self::html([$e->getMessage()]), 'done' => true];
        }

        if (!$report->wasFound()) {
            return [
                'items_removed' => false,
                'items_retained' => false,
                'messages' => self::html([__('Siren holds nothing it can find by this email address.', 'siren-affiliates')]),
                'done' => true,
            ];
        }

        $messages = $report->getMessages();

        if (!$report->isComplete()) {
            $messages[] = __('Siren could not finish erasing this customer. Run the erasure again to finish it.', 'siren-affiliates');
        }

        return [
            'items_removed' => $report->getRemoved() > 0,
            'items_retained' => $report->getRetained() > 0 || !$report->isComplete(),
            'messages' => self::html($messages),
            'done' => true,
        ];
    }

    /**
     * Eraser messages as HTML. WordPress's privacy tools put each message
     * into the page as a list item's HTML, so a message is text escaped once.
     *
     * @param list<string> $messages
     * @return list<string>
     */
    protected static function html(array $messages): array
    {
        return array_map(static fn(string $message): string => esc_html($message), $messages);
    }

    /**
     * @param mixed $emailAddress
     */
    protected function emailOf($emailAddress): ?string
    {
        return is_string($emailAddress) && trim($emailAddress) !== '' ? trim($emailAddress) : null;
    }

    /**
     * The site's account with this email address, as Siren names it.
     *
     * @return list<CustomerReference>
     */
    protected function referencesFor(string $email): array
    {
        $user = get_user_by('email', $email);

        if (!$user || (int) $user->ID <= 0) {
            return [];
        }

        return [new CustomerReference(self::USER_TYPE, (string) $user->ID)];
    }
}
