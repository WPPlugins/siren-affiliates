<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\WordPress\Integration\Services\ProductOwnersPanel;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * The product owners panel on WooCommerce's product screen, a tab of the
 * product data box.
 *
 * It is the field every product screen shows ({@see ProductOwnersPanel}): up
 * to ten collaborators, saved with the product, and cleared when the product
 * is deleted for good. A product's owners are kept under `wc_product`.
 */
class ProductAdminService
{
    use ProvidesAdminFormAllowedHtml;

    public const PLATFORM = 'wc';

    public function __construct(
        protected AdminEnqueueService $scripts,
        protected ProductOwnersPanel $panel
    ) {
    }

    /**
     * @param array<string, mixed> $tabs
     * @return array<string, mixed>
     */
    protected function setupTab($tabs)
    {
        $tabs['siren_collaborator_data'] = [
            'label' => __('Product owners', 'siren-affiliates'),
            'target' => 'siren_collaborator_data',
            'class' => [],
        ];

        return $tabs;
    }

    protected function render(): void
    {
        echo wp_kses(
            '<div id="siren_collaborator_data" class="panel woocommerce_options_panel"><div class="options_group">'
            . $this->panel->render(self::PLATFORM, (int) get_the_ID())
            . '</div></div>',
            $this->getAdminFormAllowedHtml()
        );
    }

    protected function enqueueScripts(): void
    {
        $screen = get_current_screen();

        if (isset($screen->post_type) && 'product' === $screen->post_type) {
            // WooCommerce's own select2 build, which its product screen already loads.
            $this->panel->enqueue('selectWoo');
            // The tab's icon.
            $this->scripts->enqueueAdminScripts();
        }
    }

    /**
     * @param mixed $product
     */
    protected function handleSave($product): void
    {
        $productId = is_object($product) && is_callable([$product, 'get_id'])
            ? (int) call_user_func([$product, 'get_id'])
            : 0;

        // The nonce is checked before the owners are read.
        if ($productId <= 0 || !$this->panel->wasSent($_POST) || !current_user_can('edit_post', $productId)) {
            return;
        }

        $this->panel->save(self::PLATFORM, $productId, $_POST);
    }

    /**
     * @param mixed $postId
     */
    protected function handleDelete($postId): void
    {
        if (is_numeric($postId) && get_post_type((int) $postId) === 'product') {
            $this->panel->forget(self::PLATFORM, (int) $postId);
        }
    }

    public function init(): void
    {
        add_filter('woocommerce_product_data_tabs', fn($tabs) => $this->setupTab($tabs));
        add_action('woocommerce_product_data_panels', fn() => $this->render());
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('woocommerce_admin_process_product_object', fn($product) => $this->handleSave($product), 10, 1);
        add_action('before_delete_post', fn($postId) => $this->handleDelete($postId));
    }
}
