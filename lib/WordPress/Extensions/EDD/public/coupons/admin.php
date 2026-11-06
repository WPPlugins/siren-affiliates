<?php
defined('ABSPATH') || exit;


/**
 * @var string $couponCode
 * @var \Siren\Collaborators\Core\Models\Collaborator|null $collaborator The collaborator the code credits, or null.
 * @var string $pickerNote Why someone may be missing from the choices, or empty text when every collaborator is offered.
 */

// EDD 3.x renders the discount editor as a div-based form (`.edd-form`), so
// this field uses the same `edd-form-group` markup as the other discount
// fields rather than the legacy table row. The
// `form__product-assign-to-collaborators` class is shared collaborator-field
// styling reused intentionally from the product templates (not product-only).
?>

<div id="siren-assign-to-collaborator" class="edd-form-group form__product-assign-to-collaborators">
    <div id="siren_collaborator_data" class="edd-form-group__control">
        <label class="edd-form-group__label" for="siren-coupon-collaborator">
            <?php echo esc_html__('Assign to Collaborator', 'siren-affiliates'); ?>
        </label>
        <?php wp_nonce_field('siren_assign_edd_coupon_collaborator', 'siren_assign_edd_coupon_collaborator_nonce'); ?>
        <select class="edd-select edd-form-group__input" data-siren-collaborator-select2<?php if ($pickerNote !== '') : ?> data-siren-empty-note="<?php echo esc_attr($pickerNote); ?>"<?php endif; ?>
                id="siren-coupon-collaborator" name="edd_siren_coupon_collaborator" style="width: 50%;"
                data-placeholder="Choose a Collaborator..." data-allow-clear="true">
            <option value=""></option>
            <?php
            if (isset($collaborator)): ?>
                <option value="<?php echo esc_attr((string) $collaborator->getId()); ?>" selected><?php echo esc_html(\Siren\Collaborators\Core\Services\CollaboratorDisplayName::forMerchant($collaborator)); ?>
                    (<?php echo esc_html((string) $collaborator->getId()); ?>)
                </option>
            <?php
            endif; ?>
        </select>
        <p class="edd-form-group__help description">
            <?php
            echo esc_html__(
              'Set a Siren collaborator, and any program that uses coupons will award the specified collaborator when this is used at checkout.',
              'siren-affiliates'
            ); ?>
            <?php if ($pickerNote !== '') : ?>
                <?php echo esc_html($pickerNote); ?>
            <?php endif; ?>
        </p>
    </div>
</div>
