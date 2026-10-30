<?php
defined('ABSPATH') || exit;

/**
 * The product owners field every product screen shows. Rendered by
 * {@see \Siren\WordPress\Integration\Services\ProductOwnersPanel}.
 *
 * @var string $selectId
 * @var string $fieldName
 * @var bool $readable Whether the owners could be read. When they could not, the field sends nothing, so a save leaves them as they are.
 * @var string $value The chosen owner ids, split by commas.
 * @var list<array{id: int, label: string}> $owners
 * @var int $maxOwners
 * @var string $nonceAction
 * @var string $nonceField
 * @var string $helpStyle How the host screen shows a field's help: `woocommerce` or `edd` for its own help tip, or `description` for a line under the field.
 * @var list<string> $otherStores The other integrations the product sells through, by name. Empty when it sells only here.
 * @var bool $readOnly Whether the owners are changed in Siren Cloud, for a product other stores sell too. The field then shows them and sends nothing.
 * @var string $pickerNote Why someone may be missing from the choices, or empty text when every collaborator is offered.
 */

$help = trim(__('Each owner earns on every sale of this product through a program that rewards product sales.', 'siren-affiliates') . ' ' . $pickerNote);
$alsoSold = $otherStores === [] ? '' : sprintf(
    /* translators: %s: the other stores the product sells on, such as "Shopify, Siren\Vendor\Stripe" */
    __('These collaborators also earn when it sells on %s.', 'siren-affiliates'),
    implode(', ', $otherStores)
);
?>
<div class="siren-product-owners" data-siren-product-owners>
    <?php if (!$readable) : ?>
    <p class="notice notice-warning inline siren-product-owners__unreadable">
        <?php esc_html_e('Siren could not read this product\'s owners just now, so saving the product leaves them as they are. Reload the page to change them.', 'siren-affiliates'); ?>
    </p>
    <?php elseif ($readOnly) : ?>
    <p class="form-field siren-product-owners__field">
        <label><?php esc_html_e('Product owners', 'siren-affiliates'); ?></label>
        <span class="siren-product-owners__list">
            <?php echo esc_html($owners === [] ? __('No owners', 'siren-affiliates') : implode(', ', array_column($owners, 'label'))); ?>
        </span>
    </p>
    <p class="description siren-product-owners__shared">
        <?php echo esc_html($alsoSold); ?>
        <?php esc_html_e('Change its owners in Siren Cloud, where every store that sells it is shown.', 'siren-affiliates'); ?>
    </p>
    <?php else : ?>
    <?php wp_nonce_field($nonceAction, $nonceField); ?>
    <p class="form-field siren-product-owners__field">
        <label for="<?php echo esc_attr($selectId); ?>"><?php esc_html_e('Product owners', 'siren-affiliates'); ?></label>
        <select
            id="<?php echo esc_attr($selectId); ?>"
            multiple
            data-siren-collaborator-select2
            <?php if ($pickerNote !== '') : ?>data-siren-empty-note="<?php echo esc_attr($pickerNote); ?>"<?php endif; ?>
            data-siren-max-selections="<?php echo esc_attr((string) $maxOwners); ?>"
            data-siren-owners-field="<?php echo esc_attr($selectId . '-ids'); ?>"
            data-placeholder="<?php echo esc_attr(sprintf(
                /* translators: %d: the most owners a product can have */
                __('Choose up to %d collaborators', 'siren-affiliates'),
                $maxOwners
            )); ?>"
            style="width: 50%;"
        >
            <?php foreach ($owners as $owner) : ?>
                <option value="<?php echo esc_attr((string) $owner['id']); ?>" selected><?php echo esc_html($owner['label']); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="hidden" id="<?php echo esc_attr($selectId . '-ids'); ?>" name="<?php echo esc_attr($fieldName); ?>" value="<?php echo esc_attr($value); ?>">
        <?php if ($helpStyle === 'woocommerce') : ?>
        <span class="woocommerce-help-tip siren-product-owners__help" tabindex="0" data-tip="<?php echo esc_attr($help); ?>"></span>
        <?php elseif ($helpStyle === 'edd') : ?>
        <span class="edd-help-tip dashicons dashicons-editor-help siren-product-owners__help" tabindex="0" title="<?php echo esc_attr($help); ?>"></span>
        <?php endif; ?>
    </p>
    <?php if ($helpStyle === 'description') : ?>
    <p class="description siren-product-owners__help"><?php echo esc_html($help); ?></p>
    <?php endif; ?>
    <?php if ($alsoSold !== '') : ?>
    <p class="description siren-product-owners__shared"><?php echo esc_html($alsoSold); ?></p>
    <?php endif; ?>
    <?php endif; ?>
</div>
