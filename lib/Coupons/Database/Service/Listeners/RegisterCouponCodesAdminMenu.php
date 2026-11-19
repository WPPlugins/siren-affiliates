<?php

namespace Siren\Coupons\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Roles\Grants\WordPressCapabilities;
use Siren\StoreRecords\Service\Services\RecordCapabilityService;
use Siren\Translations\Core\Services\TranslationService;
use Throwable;

/**
 * Adds "Coupon codes" under the Siren admin menu on a site that keeps its own
 * coupons, when an active integration provides coupons or coupons already
 * exist. The page stays reachable by its address either way, and explains
 * itself when nothing provides coupons.
 *
 * @implements CanHandle<Ready>
 */
class RegisterCouponCodesAdminMenu implements CanHandle
{
    public const PAGE = 'siren_coupon_codes';

    public function __construct(
        protected CanRender $template,
        protected CanResolvePaths $pathResolver,
        protected TranslationService $translator,
        protected RecordCapabilityService $capabilities
    ) {
    }

    public function handle(Event $event): void
    {
        // WordPress only. Siren Cloud and the test harness load the same
        // package without WordPress.
        if (!function_exists('add_action')) {
            return;
        }

        add_action('admin_menu', function () {
            add_submenu_page(
                // A page under a parent no menu shows stays reachable by its
                // address, as the Siren admin's other hidden screens do.
                $this->shown() ? 'siren_main_menu' : ' ',
                $this->translator->translate('Coupon codes'),
                $this->translator->translate('Coupon codes'),
                WordPressCapabilities::toRead(Alias::class),
                self::PAGE,
                fn() => $this->renderTemplate('wpl::public/templates/admin/screens/coupon-codes')
            );
        });
    }

    protected function shown(): bool
    {
        try {
            $coupon = $this->capabilities->forCurrentMember()['coupon'] ?? null;
        } catch (Throwable $e) {
            return false;
        }

        return $coupon !== null && $coupon->isShown();
    }

    private function renderTemplate(string $template): void
    {
        try {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template renders a single React mount container; dynamic values are escaped by the template itself.
            echo $this->template->render($this->pathResolver->getPath($template));
        } catch (TemplateNotFound $exception) {
            wp_die(esc_html($exception->getMessage()));
        }
    }
}
