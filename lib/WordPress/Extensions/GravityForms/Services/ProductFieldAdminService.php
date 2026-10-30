<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\WordPress\Integration\Services\ProductOwnersPanel;

/**
 * The product owners field in the settings of a Gravity Forms product field.
 *
 * A form's product fields are what Gravity Forms sells, so each is a product
 * whose owners are kept under `gf_product`, by form and field (`3__5`). The
 * field is the one every product screen shows ({@see ProductOwnersPanel}): up
 * to ten collaborators, with the same rules.
 *
 * Gravity Forms edits a form in the browser and saves it whole, so the field
 * works in three steps:
 *
 * - The form editor lists each product field's owners as the page loads
 *   ({@see self::OWNERS_ATTRIBUTE}). A field whose owners can't be read is
 *   listed as unreadable, and its settings say so instead of offering a
 *   choice, so saving the form leaves its owners as they are.
 * - Choosing owners writes them into that field's settings
 *   ({@see self::OWNERS_PROPERTY}) with the field's nonce
 *   ({@see self::NONCE_PROPERTY}). A field nobody touched sends nothing, and
 *   a field whose owners were all removed sends an empty list, which clears
 *   them.
 * - Saving the form keeps those two settings out of the stored form, so they
 *   never travel in an export, and saves each field's owners once the form is
 *   saved, as long as the person may edit forms and the nonce checks out.
 *
 * A product field deleted from its form, and every product field of a form
 * deleted for good, loses its owners. Older forms kept one owner in a
 * `sirenCollaborator` setting beside the `gf_product` link. The link is what
 * counts, so a field with one owner from before shows it as a list of one,
 * and the older setting is dropped the next time the form is saved.
 */
class ProductFieldAdminService
{
    public const PLATFORM = 'gf';

    /** The field setting the editor writes the chosen owner ids into, split by commas. */
    public const OWNERS_PROPERTY = 'sirenProductOwners';

    /** The field setting that carries the owners field's nonce beside them. */
    public const NONCE_PROPERTY = 'sirenProductOwnersNonce';

    /** The setting older forms kept a field's one owner in. */
    public const LEGACY_PROPERTY = 'sirenCollaborator';

    /** The attribute that lists each product field's owners for the editor, by field id. */
    public const OWNERS_ATTRIBUTE = 'data-siren-product-owners';

    /** The class of the setting, which the editor shows for product fields. */
    public const SETTING_CLASS = 'siren_product_owners_setting';

    public const SCRIPT_HANDLE = 'siren-gf-product-owners';

    /** The select2 build Gravity Forms loads on its form editor. */
    public const SELECT2_HANDLE = 'gform_selectwoo';

    /**
     * Owner choices read from a form being saved, waiting for the save to
     * finish, by form id then product id.
     *
     * @var array<int, array<string, array<string, string>>>
     */
    protected array $pending = [];

    public function __construct(
        protected ProductOwnersPanel $panel,
        protected GravityFormsProductFields $fields,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The setting in the product field's settings: the owners field, and the
     * owners of each product field of the form, which the editor shows as a
     * field is chosen.
     *
     * @param mixed $position
     * @param mixed $formId
     */
    public function renderSetting($position, $formId): void
    {
        // Gravity Forms asks at several positions. The owners go after the standard settings.
        if ((int) $position !== 10) {
            return;
        }

        $owners = [];

        foreach ($this->fields->ofForm($this->fields->form((int) $formId)) as $product) {
            $owners[(string) $product['fieldId']] = $this->panel->owners(self::PLATFORM, $product['id']);
        }

        echo '<li class="' . esc_attr(self::SETTING_CLASS) . ' field_setting" ' . esc_attr(self::OWNERS_ATTRIBUTE) . '="' . esc_attr((string) wp_json_encode($owners)) . '">';
        echo '<p class="siren-product-owners__unreadable" style="display: none; color: #996800;">'
            . esc_html__('Siren could not read this product\'s owners just now, so saving the form leaves them as they are. Reload the page to change them.', 'siren-affiliates')
            . '</p>';
        // The field starts empty. The editor fills it in for each product field.
        echo $this->panel->render(self::PLATFORM, ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The panel escapes its own markup.
        echo '</li>';
    }

    /**
     * Takes the owner choices out of a form about to be stored, so they never
     * stay in it, and keeps them until the save finishes.
     *
     * @param mixed $formMeta
     * @param mixed $formId
     * @param mixed $metaName
     * @return mixed The form, without the choices.
     */
    public function takeChoices($formMeta, $formId = 0, $metaName = 'display_meta')
    {
        if ($metaName !== 'display_meta' || !is_array($formMeta) || !isset($formMeta['fields']) || !is_array($formMeta['fields'])) {
            return $formMeta;
        }

        $formId = (int) $formId;

        foreach ($formMeta['fields'] as $index => $field) {
            $owners = GravityFormsProductFields::value($field, self::OWNERS_PROPERTY);
            $nonce = GravityFormsProductFields::value($field, self::NONCE_PROPERTY);
            $fieldId = (int) GravityFormsProductFields::value($field, 'id');

            if ($formId > 0 && $fieldId > 0 && is_string($owners) && is_string($nonce)
                && GravityFormsProductFields::value($field, 'type') === GravityFormsProductFields::PRODUCT_TYPE) {
                $this->pending[$formId][$this->fields->productId($formId, $fieldId)] = [
                    ProductOwnersPanel::OWNERS_FIELD => $owners,
                    ProductOwnersPanel::NONCE_FIELD => $nonce,
                ];
            }

            $formMeta['fields'][$index] = self::without($field, [self::OWNERS_PROPERTY, self::NONCE_PROPERTY, self::LEGACY_PROPERTY]);
        }

        return $formMeta;
    }

    /**
     * The form was saved in the editor: saves the owners chosen for its
     * product fields, and removes the owners of the fields it deleted.
     *
     * @param mixed $form
     * @param mixed $isNew
     * @param mixed $deletedFields
     */
    public function saveChoices($form, $isNew = false, $deletedFields = []): void
    {
        $formId = (int) GravityFormsProductFields::value($form, 'id');
        $choices = $this->pending[$formId] ?? [];
        unset($this->pending[$formId]);

        if ($formId <= 0) {
            return;
        }

        foreach (is_array($deletedFields) ? $deletedFields : [] as $fieldId) {
            if ((int) $fieldId > 0) {
                $this->panel->forget(self::PLATFORM, $this->fields->productId($formId, (int) $fieldId));
            }
        }

        if ($choices === [] || !$this->mayEditForms()) {
            return;
        }

        // Only fields the form still has as products.
        $products = array_flip($this->fields->idsOfForm($form));

        foreach ($choices as $productId => $fields) {
            if (isset($products[$productId])) {
                $this->panel->save(self::PLATFORM, $productId, $fields);
            }
        }
    }

    /**
     * Removes the owners of every product field of a form deleted for good.
     *
     * @param mixed $formId
     */
    public function forgetForm($formId): void
    {
        foreach ($this->fields->idsOfForm($this->fields->form((int) $formId)) as $productId) {
            $this->panel->forget(self::PLATFORM, $productId);
        }
    }

    /**
     * Loads the owners field and the editor script on the form editor.
     *
     * @param mixed $hook
     */
    public function enqueue($hook): void
    {
        if (!is_string($hook) || strpos($hook, 'gf_edit_forms') === false) {
            return;
        }

        $this->panel->enqueue(self::SELECT2_HANDLE);

        $path = dirname(__DIR__) . '/public/assets/field-product-owners.js';

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            plugins_url('public/assets/field-product-owners.js', dirname(__DIR__) . '/bootstrap.php'),
            ['jquery', \Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService::HANDLE],
            file_exists($path) ? (string) filemtime($path) : null,
            true
        );
    }

    /**
     * Lets the owners field's scripts and styles load when Gravity Forms runs
     * in no-conflict mode.
     *
     * @param mixed $handles
     * @param list<string> $ours
     * @return mixed
     */
    public function allowHandles($handles, array $ours)
    {
        return is_array($handles) ? array_values(array_unique([...$handles, ...$ours])) : $handles;
    }

    public function init(): void
    {
        add_action('gform_field_standard_settings', fn($position, $formId) => $this->renderSetting($position, $formId), 10, 2);
        add_filter('gform_form_update_meta', fn($formMeta, $formId = 0, $metaName = 'display_meta') => $this->takeChoices($formMeta, $formId, $metaName), 10, 3);
        add_action('gform_after_save_form', fn($form, $isNew = false, $deletedFields = []) => $this->saveChoices($form, $isNew, $deletedFields), 10, 3);
        add_action('gform_before_delete_form', fn($formId) => $this->forgetForm($formId));
        add_action('admin_enqueue_scripts', fn($hook) => $this->enqueue($hook));
        add_filter('gform_noconflict_scripts', fn($handles) => $this->allowHandles($handles, [
            self::SCRIPT_HANDLE,
            \Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService::HANDLE,
            'siren-select2-js',
        ]));
        add_filter('gform_noconflict_styles', fn($handles) => $this->allowHandles($handles, ['siren-select2-css']));
    }

    /**
     * Whether the person saving may edit Gravity Forms forms, as Gravity Forms
     * itself asks: its edit capability, or the full access it gives
     * administrators.
     */
    protected function mayEditForms(): bool
    {
        return current_user_can('gravityforms_edit_forms') || current_user_can('gform_full_access');
    }

    /**
     * A field without the given settings, in the shape it came in.
     *
     * @param mixed $field
     * @param list<string> $keys
     * @return mixed
     */
    protected static function without($field, array $keys)
    {
        if (is_array($field)) {
            foreach ($keys as $key) {
                unset($field[$key]);
            }

            return $field;
        }

        if (is_object($field)) {
            $field = clone $field;

            foreach ($keys as $key) {
                unset($field->{$key});
            }
        }

        return $field;
    }
}
