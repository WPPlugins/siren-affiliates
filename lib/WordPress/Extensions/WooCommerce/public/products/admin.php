<?php
defined('ABSPATH') || exit;

/**
 * @var int $product
 */

use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

try {
    $mappings = InstanceProvider::get(MappingDatastore::class)->andWhere([
        ['column' => 'externalId', 'operator' => '=', 'value' => $product],
        ['column' => 'externalType', 'operator' => '=', 'value' => 'wc_product'],
        ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
    ]);
    $collaborators = InstanceProvider::get(CollaboratorDatastore::class)->findMultiple(Arr::pluck($mappings, 'localId'));
} catch (RecordNotFoundException $e) {
} catch (DiException $e) {
    return;
}

?>
<div id="siren_collaborator_data" class="panel woocommerce_options_panel">
    <div class="options_group">
        <?php wp_nonce_field('siren_assign_wc_product_collaborators', 'siren_assign_wc_product_collaborators_nonce'); ?>
        <p class="form-field">
            <label for="siren-coupon-collaborator">Collaborators</label>
            <select class="wc-enhanced-select" data-siren-collaborator-select2 id="siren-coupon-collaborator" name="siren-product-collaborators[]" style="width: 50%;" data-placeholder="Choose Collaborators...">
                <?php if(isset($collaborators)): ?>
                    <?php foreach($collaborators as $collaborator): ?>
                        <option value="<?php echo esc_attr($collaborator->getId()); ?>" selected><?php echo esc_html($collaborator->getFullName()); ?> (<?php echo esc_html($collaborator->getId()); ?>)</option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
            <span class="woocommerce-help-tip" tabindex="0" data-tip="Set Siren collaborators, and any program that uses product ownership will award the specified collaborators when this product is purchased."></span>
        </p>
    </div>
</div>
