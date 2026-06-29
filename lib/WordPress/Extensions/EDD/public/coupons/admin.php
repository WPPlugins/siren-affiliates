<?php
defined('ABSPATH') || exit;


use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;

/** @var string $couponCode */
try {
    if ($couponCode !== '') {
        $alias = InstanceProvider::get(CollaboratorAliasesDatastore::class)->getAliasByCode($couponCode, 'coupon');
        $collaborator = InstanceProvider::get(CollaboratorDatastore::class)->find($alias->getCollaboratorId());
    }
} catch (RecordNotFoundException $e) {
    // No alias/collaborator for this coupon yet — render an unselected dropdown.
} catch (DiException $e) {
    // DI container unavailable — fail safe and render nothing rather than
    // fataling the discount editor.
    return;
}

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
        <select class="edd-select edd-form-group__input" data-siren-collaborator-select2
                id="siren-coupon-collaborator" name="edd_siren_coupon_collaborator" style="width: 50%;"
                data-placeholder="Choose a Collaborator...">
            <option value=""></option>
            <?php
            if (isset($collaborator)): ?>
                <option value="<?php echo esc_attr($collaborator->getId()); ?>" selected><?php echo esc_html($collaborator->getFullName()); ?>
                    (<?php echo esc_html($collaborator->getId()); ?>)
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
        </p>
    </div>
</div>
