<?php
defined('ABSPATH') || exit;


use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;

try {
    /* @var array $couponData */
    $couponCode = Arr::get($couponData, 'coupon_name');
    $alias = InstanceProvider::get(CollaboratorAliasesDatastore::class)->getAliasByCode($couponCode, 'coupon');
    $collaborator = InstanceProvider::get(CollaboratorDatastore::class)->find($alias->getCollaboratorId());
} catch (RecordNotFoundException $e) {
} catch (DiException $e) {
    return;
}

?>

<!--

We are adding new container using the hook that allow us to add content into specific container.

So, we Adding closing div to make sure previous div container is closed before adding new container.

TODO Figure out clean way to handle this.

-->
</div>

<div id="siren-assign-to-collaborator" class="settings-card coupon__assign-to-collaborators">

    <h3>
        <?php
        esc_html_e('Assign To Collaborator', 'siren-affiliates'); ?>
    </h3>

    <div id="siren_collaborator_data" class="panel">
        <div class="options_group">
            <p class="form-field">
                <select class="" data-siren-collaborator-select2 id="siren-coupon-collaborator"
                        name="siren_coupon_collaborator" style="width: 50%;"
                        data-placeholder="Choose a Collaborator...">
                    <?php
                    if (isset($collaborator)): ?>
                        <option value="<?php echo esc_attr($collaborator->getId()); ?>" selected><?php echo esc_html($collaborator->getFullName()); ?>
                            (<?php echo esc_html($collaborator->getId()); ?>)
                        </option>
                    <?php
                    endif; ?>
                </select>
            </p>
            <p>
                <?php
                esc_html_e(
                  'Set a Siren collaborator, and any program that uses coupons will award the specified collaborator when this is used at checkout.',
                  'siren-affiliates'
                ); ?>
            </p>
        </div>
    </div>

    <!--  Not closing div for `siren-assign-to-collaborator` as it will be closed by `nc_after` hook -->