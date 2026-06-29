<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Core\Facades\PathResolver;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use WC_Coupon;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

class CouponAdminService
{
    use ProvidesAdminFormAllowedHtml;

    protected CanRender $render;
    protected CollaboratorDatastore $collaborators;
    protected CollaboratorAliasesDatastore $aliases;
    protected LoggerStrategy $logger;
    protected AdminEnqueueService $scripts;
    protected CanResolvePaths $pathResolver;

    public function __construct(CanResolvePaths $pathResolver, AdminEnqueueService $scripts, CanRender $render, CollaboratorDatastore $collaborators, CollaboratorAliasesDatastore $aliases, LoggerStrategy $loggerStrategy)
    {
        $this->pathResolver = $pathResolver;
        $this->scripts = $scripts;
        $this->logger = $loggerStrategy;
        $this->aliases = $aliases;
        $this->collaborators = $collaborators;
        $this->render = $render;
    }

    protected function setupTab($tabs)
    {
        $tabs['siren_collaborator_data'] = [
            'label' => 'Assign To Collaborator',
            'target' => 'siren_collaborator_data',
            'class' => [],
        ];
        return $tabs;
    }

    protected function render($coupon)
    {
        echo wp_kses(
            $this->render->render($this->pathResolver->getPath('wc::public/coupons/admin'), [
                'coupon' => $coupon
            ]),
            $this->getAdminFormAllowedHtml()
        );
    }

    protected function enqueueScripts()
    {
        $screen = get_current_screen();

        if (isset($screen->id) && $screen->id === 'shop_coupon') {
            $this->scripts->enqueueAdminScripts();
        }
    }

    protected function handleSave($postId, $coupon)
    {
        try {
            // Verify the request origin before reading any other input.
            $nonce = isset($_POST['siren_assign_wc_coupon_collaborator_nonce'])
                ? sanitize_text_field(wp_unslash($_POST['siren_assign_wc_coupon_collaborator_nonce']))
                : '';
            if (!$nonce || !wp_verify_nonce($nonce, 'siren_assign_wc_coupon_collaborator')) {
                return;
            }

            if (!($coupon instanceof WC_Coupon)) {
                return;
            }

            if (!current_user_can('edit_post', (int) $postId)) {
                return;
            }

            $collaboratorId = filter_input(INPUT_POST, 'siren-coupon-collaborator', FILTER_SANITIZE_NUMBER_INT);
            if ($collaboratorId === null || $collaboratorId === '') {
                return;
            }

            /** @var Collaborator $collaborator */
            try {
                $collaborator = $this->collaborators->find(absint($collaboratorId));
            } catch (RecordNotFoundException $e) {
                return;
            }

            // Clear matching aliases
            $this->aliases->deleteWhere([
                ['column' => 'code', 'operator' => '=', 'value' => strtoupper($coupon->get_code())],
                ['column' => 'type', 'operator' => '=', 'value' => 'coupon'],
            ]);

            // Create new alias
            $this->aliases->create([
                'code' => strtoupper($coupon->get_code()),
                'type' => 'coupon',
                'collaboratorId' => $collaborator->getId()
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init()
    {
        add_filter('woocommerce_coupon_data_tabs', fn($tabs) => $this->setupTab($tabs));
        add_action('woocommerce_coupon_data_panels', fn($id, $coupon) => $this->render($coupon), 10, 2);
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('woocommerce_coupon_options_save', fn($postId, $coupon) => $this->handleSave($postId, $coupon), 10, 2);
    }
}
