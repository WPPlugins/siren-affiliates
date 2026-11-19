<?php

namespace Siren\LiteApplication\Listeners;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Organizations\Core\Models\OrgWideRecords;
use Siren\Programs\Core\Models\Program;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Roles\Grants\WordPressCapabilities;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Models\UtilitiesAccess;

class RegisterAdminMenus
{
    /**
     * Parent slug used to register a submenu page that should NOT appear in the
     * WordPress admin sidebar.
     *
     * WordPress idiom: passing a single-space string as the parent slug to
     * `add_submenu_page()` registers the page under a non-matching parent so it
     * still has a real admin URL and capability check, but no menu item is ever
     * rendered for it. We use this for screens that are only reachable via
     * deep links (engagements, transactions edit, legacy recipe handoff).
     */
    private const HIDDEN_PARENT_SLUG = ' ';

    /**
     * Pre-computed base64 data URI for the Siren admin menu icon.
     *
     * WordPress admin menu icons accept a data URI so SVGs render at the correct
     * size and get the admin-color filter treatment. The SVG is embedded as a
     * constant to avoid a runtime filesystem read (which Plugin Check flags
     * regardless of whether the path is local or remote).
     *
     * Source: lib/LiteApplication/public/assets/icon.svg
     */
    private const MENU_ICON_DATA_URI = 'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iVVRGLTgiIHN0YW5kYWxvbmU9Im5vIj8+CjwhLS0gQ3JlYXRlZCB3aXRoIElua3NjYXBlIChodHRwOi8vd3d3Lmlua3NjYXBlLm9yZy8pIC0tPgoKPHN2ZyB3aWR0aD0iMjAiIGhlaWdodD0iMjAiIHZpZXdCb3g9IjAgMCAxMDggMTI1IiBmaWxsPSJub25lIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciPgogICAgPHBhdGggZD0iTTg2LjA5ODMgNjguMzA5OUM4Ny4wMTggNjQuOTMzMiA4Ni43MTkzIDYxLjQyOTYgODUuMzQzOCA1OC4yOTE2TDg5LjY1ODMgNTUuNzkxNkM5MS43MDI4IDYwLjA5MjggOTIuMTM2NyA2NC45MjU5IDkwLjg5MzIgNjkuNTgxMkM4OS41MTc2IDc0LjgwMTggODYuMTgwMSA3OS4xNDg4IDgxLjUyMiA4MS44NDc4TDQyLjU4NDIgMTA0LjQxTDY0LjM2NTMgNzcuMTk3NUw2My43NjA4IDg2LjM5NDdMNzkuMDQzNyA3Ny41MzkxQzgyLjU2MzUgNzUuNDk5NCA4NS4wNTQ1IDcyLjIxNzYgODYuMDk4MyA2OC4zMDk5WiIgZmlsbD0iYmxhY2siLz4KICAgIDxwYXRoIGZpbGwtcnVsZT0iZXZlbm9kZCIgY2xpcC1ydWxlPSJldmVub2RkIiBkPSJNMC4wMTU3MjA3IDMxLjE1NjhMNTMuNzg1MiAwTDEwNy41NCAzMS4xNTQ0TDEwNy41NDUgOTMuNDUzMUw1My43NzU4IDEyNC42MUwwIDkzLjQ2NzdMMC4wMTU3MjA3IDMxLjE1NjhaTTUzLjc3NzQgMTE4LjE0NkwxMDEuOTY3IDkwLjIyMjhMMTAxLjk1OCA0NS4zMzI1TDQ2LjEwNjUgNzcuNjk1N0M0My4wMTUgNzkuNDg2NiAzOS41NzI5IDgwLjQxODMgMzYuMDk1NSA4MC4zOTM5QzM0LjMzMDkgODAuNDExIDMyLjU5NjEgODAuMTgxMSAzMC44NjkyIDc5LjcxNjhDMjguNzcwNSA3OS4xNTIyIDI2Ljg0MjMgNzguMjg3NyAyNS4wODQ3IDc3LjEyMzFMMzAuMTQ5OSA3NC4xODc3QzMwLjc3ODggNzQuNDg0MyAzMS40NTk1IDc0LjcyMTggMzIuMTM2MyA3NC45MDRDMzYuMDY0MSA3NS45NjAxIDQwLjEyODcgNzUuNDE0NCA0My42MjczIDczLjM4N0w4MC4zNzUyIDUyLjA5MzVDNzUuNjk2NyA0OC42ODY1IDY5LjI0NDIgNDguMTE2NyA2My44OTkxIDUxLjIxMzdMNS41NzkyOCA4NS4wMDczTDUuNTgwODUgOTAuMjM0MUw1My43Nzc0IDExOC4xNDZaTTYxLjQyMDggNDYuOTA1MkM2OS4xNjk1IDQyLjQxNSA3OC42NzUgNDMuNzE0NyA4NC45Njg4IDQ5LjQzMThMMTAxLjk0OCAzOS41OTM1TDEwMS45NTkgMzQuMzg4Mkw1My43NzExIDYuNDQyNDZMNS41ODE2MyAzNC4zNjU0TDUuNTY5MDYgNzkuMjY4M0wxOS4yODU0IDcxLjMyMDVDMTkuMTg1NSA3MS4xNDczIDE5LjA3NTUgNzAuOTgwMyAxOC45NjQ3IDcwLjgxMzJDMTguODU1NCA3MC42NDc5IDE4Ljc0NjEgNzAuNDgyNyAxOC42NDcxIDcwLjMxMTNDMTUuOTcwNyA2NS42NTggMTUuMjQ1MSA2MC4yMTg2IDE2LjY1NTMgNTUuMDA3QzE4LjA0MzQgNDkuODA4MSAyMS4zNTk3IDQ1LjQ3MzUgMjYuMDE3IDQyLjc3NDVMNjQuOTU0OCAyMC4yMTIzTDQzLjE3NDUgNDcuNDI0OEw0My43NzkgMzguMjI3NEwyOC40OTYxIDQ3LjA4M0MyNC45OTc1IDQ5LjExMDUgMjIuNDcyIDUyLjM4MzIgMjEuNDI4OSA1Ni4yOTFDMjAuMzk4NCA2MC4yMjAyIDIwLjkyMDMgNjQuMzEyNCAyMi45NDA0IDY3LjgyMzdDMjMuMTUxMSA2OC4xOSAyMy40MjMxIDY4LjQ2MzMgMjMuNjQyNCA2OC43OTU2TDYxLjQyMDggNDYuOTA1MloiIGZpbGw9ImJsYWNrIi8+Cjwvc3ZnPgo=';

    protected TranslationService $translator;

    protected CanResolvePaths $paths;

    public function __construct(TranslationService $translator, CanResolvePaths $paths)
    {
        $this->translator = $translator;
        $this->paths = $paths;
    }

    private function renderTemplate($template)
    {
        // The screen templates are static React mount containers; include
        // them directly so no variable is echoed.
        $templateFile = $this->paths->getPath($template) . '.php';

        if (!is_file($templateFile)) {
            // Fail loud — a silently blank admin page hides a broken build.
            wp_die(esc_html("The admin screen template {$template} could not be found."));
        }

        include $templateFile;
    }

    public function register(): void
    {
        // Both tiers share the same parent page: the tabbed main-menu SPA
        // (Import / Export / Utilities / Logs, with License on licensed tiers).
        // The SPA hides tabs that don't apply to the current tier or that
        // the current user can't access, so a single template here covers
        // every tier.
        add_menu_page(
            $this->translator->translate('Siren'),
            $this->translator->translate('Siren'),
            // The tabbed screen opens on Utilities, so it takes that
            // screen's permission. A role without it still reaches the Siren
            // menu through the first screen it may open.
            WordPressCapabilities::toRead(UtilitiesAccess::class),
            'siren_main_menu',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/support'),
            self::MENU_ICON_DATA_URI,
            58
        );

        // Programs submenu — always registered so internal links to ?page=siren_programs work.
        // For lite, this is redundant with the parent page but still needed for routing.
        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Programs'),
            $this->translator->translate('Programs'),
            WordPressCapabilities::toRead(Program::class),
            'siren_programs',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/programs')
        );

        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Collaborators'),
            $this->translator->translate('Collaborators'),
            // A collaborator reads their own profile in the portal, so this
            // org-wide screen takes the org-wide list permission, which every
            // staff role holds and a collaborator never does.
            WordPressCapabilities::toRead(OrgWideRecords::class),
            'siren_collaborators',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/collaborators')
        );

        // What this setup can trigger with its programs. It reads as program
        // setup, so it takes the Programs submenu's capability.
        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Events'),
            $this->translator->translate('Events'),
            WordPressCapabilities::toRead(Program::class),
            'siren_events',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/events')
        );

        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Conversions'),
            $this->translator->translate('Conversions'),
            WordPressCapabilities::toRead(Conversion::class),
            'siren_conversions',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/conversions')
        );

        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Obligations'),
            $this->translator->translate('Obligations'),
            // Org-wide, like Collaborators: a collaborator reads only their own
            // obligations, in the portal.
            WordPressCapabilities::toRead(OrgWideRecords::class),
            'siren_obligations',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/obligations')
        );

        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Fulfillments'),
            $this->translator->translate('Fulfillments'),
            WordPressCapabilities::toRead(Fulfillment::class),
            'siren_fulfillments',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/fulfillments')
        );

        add_submenu_page(
            'siren_main_menu',
            $this->translator->translate('Transactions'),
            $this->translator->translate('Transactions'),
            WordPressCapabilities::toRead(Transaction::class),
            'siren_transactions',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/transactions')
        );

        add_submenu_page(
            self::HIDDEN_PARENT_SLUG,
            $this->translator->translate('Edit Transaction'),
            $this->translator->translate('Edit Transaction'),
            WordPressCapabilities::toRead(Transaction::class),
            'siren_transactions_edit',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/edit-transaction')
        );

        // Engagements is registered as a hidden submenu — the SPA routes
        // /engagements and /engagements/:id need a real WordPress page to land
        // on, but the only entry point users will hit is the "Engagement ID"
        // link from the conversion detail screen, so it should not appear in
        // the visible admin sidebar. Org-wide, like Collaborators: a
        // collaborator reads only their own engagements, in the portal.
        add_submenu_page(
            self::HIDDEN_PARENT_SLUG,
            $this->translator->translate('Engagements'),
            $this->translator->translate('Engagements'),
            WordPressCapabilities::toRead(OrgWideRecords::class),
            'siren_engagements',
            fn() => $this->renderTemplate('wpl::public/templates/admin/screens/engagements')
        );

        // Backwards-compat shim: the Siren website's UseRecipeModal still
        // emits handoff URLs like ?page=siren-recipe&recipe=<base64>. The
        // Import tab now lives under the Siren top-level menu, so this
        // hidden slug redirects to the new URL while preserving the payload.
        // It opens for whoever may apply a recipe, the permission the Import
        // tab's apply route checks.
        $legacyRecipeHook = add_submenu_page(
            self::HIDDEN_PARENT_SLUG,
            $this->translator->translate('Import Recipe'),
            $this->translator->translate('Import Recipe'),
            WordPressCapabilities::for(ActionTypes::Create, RecipeAccess::class),
            'siren-recipe',
            static fn() => null
        );

        if (is_string($legacyRecipeHook) && $legacyRecipeHook !== '') {
            add_action('load-' . $legacyRecipeHook, [$this, 'redirectLegacyImportRecipe']);
        }
    }

    /**
     * Forward legacy Beacon handoff URLs to the tabbed Siren screen's Import
     * tab, preserving the recipe payload. The page's load hook runs before
     * WordPress renders the admin header, so redirect headers can still be sent.
     */
    public function redirectLegacyImportRecipe(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirecting only; the destination will validate via its own auth.
        $recipeRaw = isset($_GET['recipe']) && is_string($_GET['recipe']) ? sanitize_text_field(wp_unslash($_GET['recipe'])) : '';
        $recipeParam = $recipeRaw !== '' ? '&recipe=' . rawurlencode($recipeRaw) : '';

        wp_safe_redirect(admin_url('admin.php?page=siren_main_menu&route=/import' . $recipeParam));
        exit;
    }

}
