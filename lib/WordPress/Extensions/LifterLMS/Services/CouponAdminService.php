<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Coupon;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService;

class CouponAdminService
{
    public function __construct(
        protected CanResolveUrls $urlResolver,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorAliasesDatastore $aliases,
        protected LoggerStrategy $logger,
        protected CollaboratorSelect2EnqueueService $collaboratorSelect2
    )
    {
    }

    protected function setupFields($fields)
    {
        try {
            $coupon = new LLMS_Coupon(get_the_ID());

            $alias = $this->aliases->getAliasByCode($coupon->title, 'coupon');
            $collaborator = $this->collaborators->find($alias->getCollaboratorId());

            $value = '';

            $value = [$collaborator->getId() => $collaborator->getFullName() . ' ('.$collaborator->getId().')'];
        } catch (RecordNotFoundException $e) {
            $collaborator = null;
        }


        $fields[] = [
            'title' => '<span class="siren-collaborator">Assign To Collaborator</span>',
            'fields' => [
                [
                    'type' => 'select',
                    'label' => 'Collaborator',
                    'desc' => 'Any program that uses coupons will award the specified collaborator when this is used at checkout.',
                    'id' => 'siren-coupon-collaborator',
                    'class' => 'input-full llms-select2',
                    'selected' => $collaborator ? $collaborator->getId() : null,
                    'value' => $value,
                    'data_attributes' => [
                        'siren-collaborator-select2' => '',
                        'placeholder' => "Choose a Collaborator..."
                    ],
                ]
            ]
        ];

        return $fields;
    }

    protected function enqueueScripts()
    {
        $screen = get_current_screen();

        if (isset($screen->id) && $screen->id === 'llms_coupon') {
            $this->collaboratorSelect2->enqueue();

            $svg = $this->urlResolver->getUrl('llms::public/assets/icon-auto.svg');

            wp_register_style(
                'siren_collaborator_data_tab_styles',
                $this->urlResolver->getUrl('llms::public/coupon-styles.css'),
                array(),
                '1.0.0'
            );
            wp_add_inline_style('siren_collaborator_data_tab_styles', "
            .llms-nav-link>.siren-collaborator:before {
                    background-image: url('" . esc_url($svg) . "')!important;
                }
            ");
            wp_enqueue_style('siren_collaborator_data_tab_styles');
        }
    }

    protected function handleSave($postId)
    {
        try {
            // Verify the request origin before reading any other input.
            $nonce = isset($_POST['_wpnonce'])
                ? sanitize_text_field(wp_unslash($_POST['_wpnonce']))
                : '';
            if (!$nonce || !wp_verify_nonce($nonce, 'update-post_' . $postId)) {
                return;
            }

            if (!current_user_can('edit_post', $postId)) {
                return;
            }

            $collaboratorId = filter_input(INPUT_POST, 'siren-coupon-collaborator', FILTER_SANITIZE_NUMBER_INT);
            if ($collaboratorId === null || $collaboratorId === '') {
                return;
            }

            $couponCode = (new LLMS_Coupon($postId))->title;

            /** @var Collaborator $collaborator */
            try {
                $collaborator = $this->collaborators->find(absint($collaboratorId));
            } catch (RecordNotFoundException $e) {
                return;
            }

            // Clear matching aliases
            $this->aliases->deleteWhere([
                ['column' => 'code', 'operator' => '=', 'value' => strtoupper($couponCode)],
                ['column' => 'type', 'operator' => '=', 'value' => 'coupon'],
            ]);

            // Create new alias
            $this->aliases->create([
                'code' => strtoupper($couponCode),
                'type' => 'coupon',
                'collaboratorId' => $collaborator->getId()
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init()
    {
        add_filter('llms_metabox_fields_lifterlms_coupon', fn($fields) => $this->setupFields($fields));
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('save_post_llms_coupon', fn($postId) => $this->handleSave($postId));
    }
}
