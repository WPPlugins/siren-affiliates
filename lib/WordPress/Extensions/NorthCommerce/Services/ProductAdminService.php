<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\WordPress\Integration\Services\ProductOwnersPanel;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * The product owners card on North Commerce's product screen.
 *
 * It is the field every product screen shows ({@see ProductOwnersPanel}): up
 * to ten collaborators, saved with the product, and cleared when the product
 * is deleted for good. A product's owners are kept under `nc_product`.
 *
 * North Commerce saves a product over admin-ajax, and sends the form's fields
 * inside `data`, one value for each field name. The owners travel in the
 * field's hidden input as text split by commas, so every owner arrives.
 */
class ProductAdminService
{
    use ProvidesAdminFormAllowedHtml;

    public const PLATFORM = 'nc';

    public function __construct(protected ProductOwnersPanel $panel)
    {
    }

    /**
     * Adds the card below the product form's variants.
     *
     * @param mixed $templatePath
     * @param mixed $root
     * @param mixed $hookName
     * @param mixed $templateVars
     */
    protected function render($templatePath, $root, $hookName, $templateVars): void
    {
        if ($root !== 'admin' || $hookName !== 'product_form_variants') {
            return;
        }

        $productId = Arr::dot(is_array($templateVars) ? $templateVars : [], 'product.id');

        echo wp_kses(
            '<div id="siren-assign-to-collaborator" class="settings-card form__product-assign-to-collaborators"><h3>'
            . esc_html__('Product owners', 'siren-affiliates')
            . '</h3><div id="siren_collaborator_data">'
            . $this->panel->render(self::PLATFORM, is_numeric($productId) ? (int) $productId : 0)
            . '</div></div>',
            $this->getAdminFormAllowedHtml()
        );
    }

    /**
     * Saves the owners a product's card sent.
     *
     * @param mixed $productId
     */
    protected function handleSave($productId): void
    {
        $productId = is_numeric($productId) ? (int) $productId : 0;
        $fields = $this->submittedFields();

        // The nonce is checked before the owners are read.
        if ($productId <= 0 || !$this->panel->wasSent($fields) || !current_user_can('manage_options')) {
            return;
        }

        $this->panel->save(self::PLATFORM, $productId, $fields);
    }

    /**
     * Removes the owners of a product deleted for good.
     *
     * @param mixed $productId
     */
    protected function handleDelete($productId): void
    {
        if (is_numeric($productId)) {
            $this->panel->forget(self::PLATFORM, (int) $productId);
        }
    }

    /**
     * The fields the product form sent: North Commerce's own form sends them
     * inside `data`.
     *
     * @return array<mixed>
     */
    protected function submittedFields(): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the panel checks its own nonce before reading the owners.
        $data = $_POST['data'] ?? null;

        return is_array($data) ? $data : $_POST;
    }

    protected function enqueueScripts(): void
    {
        $screen = get_current_screen();

        // Only on North Commerce's product screen.
        if (isset($screen->id) && $screen->id === 'north-commerce_page_north-commerce-products') {
            $this->panel->enqueue();
        }
    }

    public function init(): void
    {
        add_action(
            'nc_after_template',
            fn($templatePath, $root, $hookName, $templateVars) => $this->render($templatePath, $root, $hookName, $templateVars),
            10,
            4
        );
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('north-commerce/product/created', fn($productId) => $this->handleSave($productId));
        add_action('north-commerce/product/update/success', fn($productId) => $this->handleSave($productId));
        add_action('north-commerce/product/deleted', fn($productId) => $this->handleDelete($productId));
    }
}
