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
    $productId = Arr::dot($productData, 'product.id');
    $mappings = InstanceProvider::get(MappingDatastore::class)->andWhere([
      ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
      ['column' => 'externalType', 'operator' => '=', 'value' => 'nc_product'],
      ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
    ]);
    $collaborators = InstanceProvider::get(CollaboratorDatastore::class)->findMultiple(
      Arr::pluck(
        $mappings,
        'localId'
      )
    );
} catch (RecordNotFoundException $e) {
} catch (DiException $e) {
    return;
}

?>
<div id="siren-assign-to-collaborator" class="settings-card form__product-assign-to-collaborators">
    <?php wp_nonce_field('siren_assign_nc_product_collaborator', 'siren_assign_nc_product_collaborator_nonce'); ?>

    <h3>
        <?php
        esc_html_e('Assign To Collaborator', 'siren-affiliates'); ?>
    </h3>


    <div id="siren_collaborator_data" class="">
        <div class="options_group">
            <p class="form-field">
                <select class="" data-siren-collaborator-select2 id="siren-product-collaborator"
                        name="siren_product_collaborator" style="width: 50%;"
                        data-placeholder="Choose a Collaborator...">
                    <?php
                    if (isset($collaborators)): ?>
                        <?php
                        foreach ($collaborators as $collaborator): ?>
                            <option value="<?php echo esc_attr($collaborator->getId()); ?>" selected><?php echo esc_html($collaborator->getFullName()); ?>
                                (<?php echo esc_html($collaborator->getId()); ?>)
                            </option>
                        <?php
                        endforeach; ?>
                    <?php
                    endif; ?>
                </select>
            </p>
        </div>
        <p>
            <?php
            esc_html_e(
              'Set Siren collaborators, and any program that uses product ownership will award the specified collaborators when this product is purchased.',
              'siren-affiliates'
            ); ?>
        </p>

    </div>
</div>
