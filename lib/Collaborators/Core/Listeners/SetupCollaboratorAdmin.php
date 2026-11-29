<?php

namespace Siren\Collaborators\Core\Listeners;

use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Roles\Enums\Roles;
use Siren\Translations\Core\Services\TranslationService;

class SetupCollaboratorAdmin implements CanHandle
{
    use WithInstanceCache;

    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected TranslationService $translator;

    public function __construct(
        CollaboratorDatastore $collaborator,
        LoggerStrategy $logger,
        TranslationService $translator
    )
    {
        $this->logger = $logger;
        $this->collaborators = $collaborator;
        $this->translator = $translator;
    }

    protected function getCollaborator(): ?Collaborator
    {
        return $this->getFromInstanceCache('collaborator', function () {
            $user = wp_get_current_user();
            try {
                $collaborator = $this->collaborators->getCollaboratorFromUserId($user->ID);

                // A buyer a program pays only in points gets no admin menu.
                return $collaborator instanceof Collaborator && $collaborator->isForCollaboratorScreens() ? $collaborator : null;
            } catch (RecordNotFoundException $e) {
                return null;
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return null;
            }
        });
    }

    /**
     * Register the collaborator admin menu.
     *
     * Presents a single top-level "Siren" menu with Dashboard, Rewards, Performance,
     * Coupons, and Profile as submenus. Each page renders an empty React mount
     * container; the React assets are enqueued by EnqueueReactAdminAssets based on
     * the admin page hook suffix.
     *
     * The parent menu title is "Siren" so submenu hooks follow the `siren_page_*`
     * convention (matching the main admin menu) while remaining distinct by slug.
     *
     * @return void
     */
    protected function loadSubmenus()
    {
        if (!$this->getCollaborator()) {
            return;
        }

        $capability = 'siren_' . Roles::Collaborator;
        $parentSlug = 'siren_collaborator';

        // Top-level parent. Uses a dedicated slug (siren_collaborator) so the
        // Dashboard submenu can keep its historical slug siren_collaborator_dashboard
        // without triggering WordPress' double-callback behavior when a submenu
        // shares a slug with its parent. The parent's auto-generated mirror
        // submenu is removed below in removeParentMirrorSubmenu().
        add_menu_page(
            $this->translator->translate('Siren'),
            $this->translator->translate('Siren'),
            $capability,
            $parentSlug,
            fn() => $this->renderReactContainer('siren-collaborator-dashboard'),
            'dashicons-dashboard',
            // Decimal: position 59 is core's separator2 slot, and an
            // integer there can clobber the separator for other plugins.
            58.6
        );

        add_submenu_page(
            $parentSlug,
            $this->translator->translate('Dashboard'),
            $this->translator->translate('Dashboard'),
            $capability,
            'siren_collaborator_dashboard',
            fn() => $this->renderReactContainer('siren-collaborator-dashboard')
        );

        add_submenu_page(
            $parentSlug,
            $this->translator->translate('Rewards'),
            $this->translator->translate('Rewards'),
            $capability,
            'siren_collaborator_rewards',
            fn() => $this->renderReactContainer('siren-collaborator-rewards')
        );

        add_submenu_page(
            $parentSlug,
            $this->translator->translate('Performance'),
            $this->translator->translate('Performance'),
            $capability,
            'siren_collaborator_performance',
            fn() => $this->renderReactContainer('siren-collaborator-performance')
        );

        add_submenu_page(
            $parentSlug,
            $this->translator->translate('Coupons'),
            $this->translator->translate('Coupons'),
            $capability,
            'siren_collaborator_coupons',
            fn() => $this->renderReactContainer('siren-collaborator-coupons')
        );

        add_submenu_page(
            $parentSlug,
            $this->translator->translate('Profile'),
            $this->translator->translate('Profile'),
            $capability,
            'siren_collaborator_profile',
            fn() => $this->renderReactContainer('siren-collaborator-profile')
        );
    }

    /**
     * Render a div container for React to mount to.
     *
     * @param string $containerId The ID of the container div
     * @return void
     */
    protected function renderReactContainer(string $containerId): void
    {
        echo '<div id="' . esc_attr($containerId) . '"></div>';
    }

    /**
     * Remove the auto-generated parent mirror submenu so clicking the top-level
     * "Siren" entry in the sidebar lands on the first explicit submenu
     * (Dashboard) instead of a duplicate labeled "Siren". Runs on admin_menu at
     * priority 100 so the sub-menu array is fully populated by loadSubmenus()
     * before the removal.
     */
    protected function removeParentMirrorSubmenu(): void
    {
        if (!$this->getCollaborator()) {
            return;
        }

        remove_submenu_page('siren_collaborator', 'siren_collaborator');
    }

    public function handle(Event $event): void
    {
        add_action('admin_menu', fn() => $this->loadSubmenus());
        add_action('admin_menu', fn() => $this->removeParentMirrorSubmenu(), 100);
    }
}
