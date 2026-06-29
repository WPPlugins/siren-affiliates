<?php
defined('ABSPATH') || exit;

/**
 * @var WC_Coupon $coupon
 */

use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;

try {
    $alias = InstanceProvider::get(CollaboratorAliasesDatastore::class)->getAliasByCode($coupon->get_code(), 'coupon');
    $collaborator = InstanceProvider::get(CollaboratorDatastore::class)->find($alias->getCollaboratorId());
} catch (RecordNotFoundException $e) {
} catch (DiException $e) {
    return;
}
?>
<div id="siren_collaborator_data" class="panel woocommerce_options_panel">
    <div class="options_group">
        <?php wp_nonce_field('siren_assign_wc_coupon_collaborator', 'siren_assign_wc_coupon_collaborator_nonce'); ?>
        <p class="form-field">
            <label for="siren-coupon-collaborator">Collaborator</label>
            <select class="wc-enhanced-select" data-siren-collaborator-select2 id="siren-coupon-collaborator" name="siren-coupon-collaborator" style="width: 50%;" data-placeholder="Choose a Collaborator...">
                <?php if(isset($collaborator)): ?>
                <option value="<?php echo esc_attr($collaborator->getId()); ?>" selected><?php echo esc_html($collaborator->getFullName()); ?> (<?php echo esc_html($collaborator->getId()); ?>)</option>
                <?php endif; ?>
                </select>
            <span class="woocommerce-help-tip" tabindex="0" data-tip="Set a Siren collaborator, and any program that uses coupons will award the specified collaborator when this is used at checkout."></span>
        </p>
    </div>
</div>
