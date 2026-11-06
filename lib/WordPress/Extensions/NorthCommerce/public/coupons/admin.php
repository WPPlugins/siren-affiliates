<?php
defined('ABSPATH') || exit;


/**
 * @var array<string, mixed> $couponData
 * @var \Siren\Collaborators\Core\Models\Collaborator|null $collaborator The collaborator the code credits, or null.
 * @var string $pickerNote Why someone may be missing from the choices, or empty text when every collaborator is offered.
 */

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
                <select class="" data-siren-collaborator-select2<?php if ($pickerNote !== '') : ?> data-siren-empty-note="<?php echo esc_attr($pickerNote); ?>"<?php endif; ?> data-allow-clear="true" id="siren-coupon-collaborator"
                        name="siren_coupon_collaborator" style="width: 50%;"
                        data-placeholder="Choose a Collaborator...">
                    <option value=""></option>
                    <?php
                    if (isset($collaborator)): ?>
                        <option value="<?php echo esc_attr((string) $collaborator->getId()); ?>" selected><?php echo esc_html(\Siren\Collaborators\Core\Services\CollaboratorDisplayName::forMerchant($collaborator)); ?>
                            (<?php echo esc_html((string) $collaborator->getId()); ?>)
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
            <?php if ($pickerNote !== '') : ?>
            <p class="description siren-coupon-collaborator__help"><?php echo esc_html($pickerNote); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!--  Not closing div for `siren-assign-to-collaborator` as it will be closed by `nc_after` hook -->