<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Roles\Grants\WordPressCapabilities;
use Siren\StoreRecords\Service\Services\RecordCapabilityService;
use Siren\Translations\Core\Services\TranslationService;

/**
 * Adds Customers to the Siren admin menu where an active integration
 * provides customers, or customers are kept from before. Elsewhere the page
 * still exists at its address, out of the menu, and says why it is empty,
 * so a saved link never redirects.
 *
 * A site connected to Siren Cloud keeps no customers here, so the page is
 * never added there.
 *
 * @implements CanHandle<Ready>
 */
class RegisterCustomersAdminScreen implements CanHandle
{
    public const SLUG = 'siren_customers';

    /** WordPress's way to add a page without a menu item. */
    private const HIDDEN_PARENT_SLUG = ' ';

    public function __construct(
        protected TranslationService $translator,
        protected ?RecordCapabilityService $records = null
    ) {
    }

    public function handle(Event $event): void
    {
        // After the edition adds the Siren menu.
        add_action('admin_menu', [$this, 'register'], 20);
    }

    public function register(): void
    {
        $capabilities = $this->records?->forCurrentMember() ?? [];
        $customers = $capabilities['customer'] ?? null;

        if ($customers === null) {
            return;
        }

        add_submenu_page(
            $customers->isShown() ? 'siren_main_menu' : self::HIDDEN_PARENT_SLUG,
            $this->translator->translate('Customers'),
            $this->translator->translate('Customers'),
            WordPressCapabilities::toRead(Opportunity::class),
            self::SLUG,
            [$this, 'render']
        );
    }

    public function render(): void
    {
        echo '<div class="wrap"><div id="siren-customers"></div></div>';
    }
}
