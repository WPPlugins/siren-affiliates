<?php
defined('ABSPATH') || exit;


use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

try {
    $collaborators = [];

    $mappings = InstanceProvider::get(MappingDatastore::class)->andWhere([
      ['column' => 'externalId', 'operator' => '=', 'value' => $externalId],
      ['column' => 'externalType', 'operator' => '=', 'value' => $externalType],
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
    <div id="siren_collaborator_data" class="edd-form-group edd-product-options-wrapper">
        <?php wp_nonce_field('siren_assign_edd_product_collaborator', 'siren_assign_edd_product_collaborator_nonce'); ?>
        <p>
            <?php
            echo esc_html__(
              'Set Siren collaborators, and any program that uses download ownership will award the specified collaborators when this download is purchased.',
              'siren-affiliates'
            ); ?>
        </p>
        <div class="edd-form-group__control">
            <select class="edd-select edd-form-group__input" id="siren-product-collaborator"
                    name="edd_siren_product_collaborator" style="width: 50%;"
                    data-siren-collaborator-select2>
                <?php
                if (isset($collaborators)): ?>
                    <?php
                    foreach ($collaborators as $collaborator): ?>
                        <option value="<?php echo esc_attr($collaborator->getId()); ?>"><?php echo esc_html($collaborator->getFullName()); ?>
                            (<?php echo esc_html($collaborator->getId()); ?>)
                        </option>
                    <?php
                    endforeach; ?>
                <?php
                endif; ?>
            </select>
        </div>
    </div>
</div>
