<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Services\MappingSetService;
use Siren\WordPress\Extensions\GravityForms\Adapters\GravityFormsFieldIdAdapter;

class ProductFieldAdminService
{
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected MappingDatastore $mappings;
    protected MappingSetService $mappingSet;
    protected GravityFormsFieldIdAdapter $fieldIdAdapter;

    public function __construct(
        CollaboratorDatastore $collaborators,
        MappingDatastore      $mappings,
        MappingSetService     $mappingSet,
        GravityFormsFieldIdAdapter $fieldIdAdapter,
        LoggerStrategy        $loggerStrategy
    )
    {
        $this->logger = $loggerStrategy;
        $this->collaborators = $collaborators;
        $this->mappings = $mappings;
        $this->mappingSet = $mappingSet;
        $this->fieldIdAdapter = $fieldIdAdapter;
    }

    /**
     * Add the "Assign To Collaborator" setting to product fields
     */
    protected function addCollaboratorSetting($position, $form_id)
    {
        // Only add the setting for product fields at position 10 (after standard settings)
        if ($position !== 10) {
            return;
        }

        $form = \GFAPI::get_form($form_id);
        if (!$form) {
            return;
        }

        // Get all active collaborators for the select dropdown
        try {
            $allCollaborators = $this->collaborators->andWhere([
                ['column' => 'status', 'operator' => '=', 'value' => 'active']
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $allCollaborators = [];
        }

        $collaboratorOptions = [];
        /** @var Collaborator $collaborator */
        foreach ($allCollaborators as $collaborator) {
            $collaboratorOptions[] = [
                'label' => $collaborator->getFullName() . ' (' . $collaborator->getId() . ')',
                'value' => $collaborator->getId()
            ];
        }

        ?>
        <li class="siren_collaborator_setting field_setting">
            <label for="field_siren_collaborator" class="section_label">
                <?php esc_html_e('Assign To Collaborator', 'siren-affiliates'); ?>
                <?php gform_tooltip('form_field_siren_collaborator'); ?>
            </label>
            <select id="field_siren_collaborator" class="field_siren_collaborator"
                    onchange="SetFieldProperty('sirenCollaborator', jQuery(this).val());">
                <option value=""><?php esc_html_e('Select Collaborator...', 'siren-affiliates'); ?></option>
                <?php foreach ($collaboratorOptions as $option): ?>
                    <option value="<?php echo esc_attr($option['value']); ?>">
                        <?php echo esc_html($option['label']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </li>
        <?php
    }

    /**
     * Enqueue the field editor script on the Gravity Forms form editor page.
     *
     * The script handles wiring the collaborator setting into fieldSettings.product,
     * hydrating values on field selection, and the optional Select2 upgrade.
     */
    protected function enqueueEditorScript(): void
    {
        wp_enqueue_script(
            'siren-gf-field-collaborator-editor',
            plugins_url('public/assets/field-collaborator-editor.js', dirname(__DIR__) . '/bootstrap.php'),
            ['jquery'],
            (string) filemtime(dirname(__DIR__) . '/public/assets/field-collaborator-editor.js'),
            true
        );
    }

    /**
     * Save the collaborator mapping when the form is saved
     */
    protected function saveFieldCollaborators($form)
    {
        if (!isset($form['fields']) || !is_array($form['fields'])) {
            return $form;
        }


        $formId = $form['id'];

        foreach ($form['fields'] as $field) {
            if ($field->type === 'product' && isset($field->sirenCollaborator)) {
                $fieldId = $field->id;
                // Create composite ID using form_id__field_id format
                $compositeId = $this->fieldIdAdapter->toString($formId, $fieldId);
                $collaboratorId = $field->sirenCollaborator;

                try {
                    $this->mappingSet->replaceSet(
                        [
                            ['column' => 'externalId', 'operator' => '=', 'value' => $compositeId],
                            ['column' => 'externalType', 'operator' => '=', 'value' => 'gf_product'],
                            ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
                        ],
                        empty($collaboratorId) ? [] : [[
                            'externalId' => $compositeId,
                            'localId' => (int)$collaboratorId,
                            'localType' => 'collaborator',
                            'externalType' => 'gf_product'
                        ]]
                    );
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }
        }

        return $form;
    }

    /**
     * Add tooltip for the collaborator setting
     */
    protected function addTooltip($tooltips)
    {
        $tooltips['form_field_siren_collaborator'] = '<h6>Assign To Collaborator</h6>Associate this product field with a specific collaborator. When this product is purchased, royalties will be routed to the assigned collaborator.';
        return $tooltips;
    }

    /**
     * Initialize the service by hooking into Gravity Forms
     */
    public function init()
    {
        // Add the setting to the field editor
        add_action('gform_field_standard_settings', fn($position, $form_id) => $this->addCollaboratorSetting($position, $form_id), 10, 2);

        // Enqueue the field editor script on the GF form editor page
        add_action('gform_enqueue_scripts', fn() => $this->enqueueEditorScript());
        add_action('admin_enqueue_scripts', function ($hook) {
            if ($hook === 'toplevel_page_gf_edit_forms' || strpos((string) $hook, 'gf_edit_forms') !== false) {
                $this->enqueueEditorScript();
            }
        });

        // Save the collaborator mappings when form is saved in editor
        add_action('gform_after_save_form', fn($form, $is_new) => $this->saveFieldCollaborators($form), 10, 2);

        // Add tooltip
        add_filter('gform_tooltips', fn($tooltips) => $this->addTooltip($tooltips));
    }
}
