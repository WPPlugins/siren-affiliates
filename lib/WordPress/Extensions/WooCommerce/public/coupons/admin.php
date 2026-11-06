<?php
defined('ABSPATH') || exit;

/**
 * @var WC_Coupon $coupon
 * @var \Siren\Collaborators\Core\Models\Collaborator|null $collaborator The collaborator the code credits, or null.
 * @var string $pickerNote Why someone may be missing from the choices, or empty text when every collaborator is offered.
 */

$help = trim('Set a Siren collaborator, and any program that uses coupons will award the specified collaborator when this is used at checkout. Clear the choice to stop crediting anyone. ' . $pickerNote);
?>
<div id="siren_collaborator_data" class="panel woocommerce_options_panel">
    <div class="options_group">
        <?php wp_nonce_field('siren_assign_wc_coupon_collaborator', 'siren_assign_wc_coupon_collaborator_nonce'); ?>
        <p class="form-field">
            <label for="siren-coupon-collaborator">Collaborator</label>
            <select class="wc-enhanced-select" data-siren-collaborator-select2<?php if ($pickerNote !== '') : ?> data-siren-empty-note="<?php echo esc_attr($pickerNote); ?>"<?php endif; ?> data-allow-clear="true" id="siren-coupon-collaborator" name="siren-coupon-collaborator" style="width: 50%;" data-placeholder="Choose a Collaborator...">
                <option value=""></option>
                <?php if(isset($collaborator)): ?>
                <option value="<?php echo esc_attr((string) $collaborator->getId()); ?>" selected><?php echo esc_html(\Siren\Collaborators\Core\Services\CollaboratorDisplayName::forMerchant($collaborator)); ?> (<?php echo esc_html((string) $collaborator->getId()); ?>)</option>
                <?php endif; ?>
                </select>
            <span class="woocommerce-help-tip" tabindex="0" data-tip="<?php echo esc_attr($help); ?>"></span>
        </p>
    </div>
</div>
