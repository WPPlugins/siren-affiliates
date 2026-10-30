<?php

namespace Siren\WordPress\Extensions\EDD\Services;

use Siren\WordPress\Integration\Services\ProductOwnersPanel;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * The product owners box on Easy Digital Downloads' download screen.
 *
 * It is the field every product screen shows ({@see ProductOwnersPanel}): up
 * to ten collaborators, saved with the download, and cleared when the
 * download is deleted for good. A download's owners are kept under
 * `edd_product`.
 */
class ProductAdminService
{
    use ProvidesAdminFormAllowedHtml;

    public const PLATFORM = 'edd';

    /** The id of the box on the download screen. */
    public const META_BOX_ID = 'edd_siren_product_collaborator';

    public function __construct(protected ProductOwnersPanel $panel)
    {
    }

    /**
     * Adds the box to the download screen.
     */
    protected function addMetaBox(): void
    {
        add_meta_box(
            self::META_BOX_ID,
            __('Product owners', 'siren-affiliates'),
            [$this, 'renderMetaBox'],
            'download',
            'normal',
            'high'
        );
    }

    /**
     * The box's content: the product owners field.
     *
     * @param mixed $post
     */
    public function renderMetaBox($post = null): void
    {
        $postId = is_object($post) && isset($post->ID) ? (int) $post->ID : (int) get_the_ID();

        echo wp_kses(
            '<div id="siren_collaborator_data" class="edd-form-group edd-product-options-wrapper">'
            . $this->panel->render(self::PLATFORM, $postId)
            . '</div>',
            $this->getAdminFormAllowedHtml()
        );
    }

    /**
     * Saves the owners a download's box sent.
     *
     * @param mixed $productId
     */
    protected function handleSave($productId): void
    {
        $productId = is_numeric($productId) ? (int) $productId : 0;

        // The nonce is checked before the owners are read.
        if ($productId <= 0 || !$this->panel->wasSent($_POST)) {
            return;
        }

        if ((function_exists('edd_doing_autosave') && edd_doing_autosave()) || !current_user_can('edit_post', $productId)) {
            return;
        }

        $this->panel->save(self::PLATFORM, $productId, $_POST);
    }

    /**
     * Removes the owners of a download deleted for good.
     *
     * @param mixed $productId
     */
    protected function handleDelete($productId): void
    {
        if (is_numeric($productId)) {
            $this->panel->forget(self::PLATFORM, (int) $productId);
        }
    }

    protected function enqueueScripts(): void
    {
        $screen = get_current_screen();

        if (isset($screen->post_type) && $screen->post_type === 'download') {
            $this->panel->enqueue();
        }
    }

    public function init(): void
    {
        add_action('add_meta_boxes_download', fn() => $this->addMetaBox(), 9);
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('save_post_download', fn($postId) => $this->handleSave($postId), 8, 1);
        add_action('delete_post_download', fn($postId) => $this->handleDelete($postId), 10, 1);
    }
}
