<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use Siren\WordPress\Extensions\GravityForms\Adapters\GravityFormsFieldIdAdapter;

/**
 * The products a site sells through Gravity Forms: each form's product fields.
 *
 * A product field is named by its form and field together, `3__5` for field
 * 5 of form 3 ({@see GravityFormsFieldIdAdapter}), because a field's number
 * is only unique within its form. That id is what a sale's product line
 * names and what the field's owners are kept by (`gf_product`).
 */
class GravityFormsProductFields
{
    /** The field type of a Gravity Forms product. */
    public const PRODUCT_TYPE = 'product';

    public function __construct(protected GravityFormsFieldIdAdapter $ids)
    {
    }

    /**
     * Whether Gravity Forms runs, so its forms can be read.
     */
    public function isAvailable(): bool
    {
        return class_exists('GFAPI');
    }

    /**
     * The product id of one field of one form, such as `3__5`.
     */
    public function productId(int $formId, int $fieldId): string
    {
        return $this->ids->toString($formId, $fieldId);
    }

    /**
     * The product fields of one form, in the form's order.
     *
     * @param mixed $form A form as Gravity Forms hands it over, its fields arrays or field objects.
     * @return list<array{id: string, formId: int, fieldId: int, label: string, inputType: string|null, formTitle: string}>
     */
    public function ofForm($form): array
    {
        $formId = (int) self::value($form, 'id');
        $fields = self::value($form, 'fields');

        if ($formId <= 0 || !is_array($fields)) {
            return [];
        }

        $products = [];

        foreach ($fields as $field) {
            $fieldId = (int) self::value($field, 'id');

            if ($fieldId <= 0 || self::value($field, 'type') !== self::PRODUCT_TYPE) {
                continue;
            }

            $label = trim((string) (self::value($field, 'adminLabel') ?: self::value($field, 'label')));
            $inputType = self::value($field, 'inputType');

            $products[] = [
                'id' => $this->ids->toString($formId, $fieldId),
                'formId' => $formId,
                'fieldId' => $fieldId,
                'label' => $label !== '' ? $label : sprintf('Product %d', $fieldId),
                'inputType' => is_string($inputType) && $inputType !== '' ? $inputType : null,
                'formTitle' => trim((string) self::value($form, 'title')),
            ];
        }

        return $products;
    }

    /**
     * The ids of one form's product fields.
     *
     * @param mixed $form
     * @return list<string>
     */
    public function idsOfForm($form): array
    {
        return array_column($this->ofForm($form), 'id');
    }

    /**
     * Every form that is not in the trash, oldest first, active or not.
     *
     * @return list<array<string, mixed>>
     */
    public function forms(): array
    {
        if (!$this->isAvailable()) {
            return [];
        }

        $forms = \GFAPI::get_forms(null, false, 'id', 'ASC');

        return is_array($forms) ? array_values(array_filter($forms, 'is_array')) : [];
    }

    /**
     * One form, whatever its status, or null.
     *
     * @return array<string, mixed>|null
     */
    public function form(int $formId): ?array
    {
        if ($formId <= 0 || !$this->isAvailable()) {
            return null;
        }

        $form = \GFAPI::get_form($formId);

        return is_array($form) ? $form : null;
    }

    /**
     * The form and field a product id names, or null when it names no
     * product field of a form the site has.
     *
     * @return array{form: array<string, mixed>, product: array{id: string, formId: int, fieldId: int, label: string, inputType: string|null, formTitle: string}}|null
     */
    public function find(string $productId): ?array
    {
        $parts = $this->ids->toArray($productId);

        if ($parts === null || !ctype_digit($parts['formId']) || !ctype_digit($parts['fieldId'])) {
            return null;
        }

        $form = $this->form((int) $parts['formId']);

        if ($form === null) {
            return null;
        }

        foreach ($this->ofForm($form) as $product) {
            if ($product['id'] === $productId) {
                return ['form' => $form, 'product' => $product];
            }
        }

        return null;
    }

    /**
     * A form's status as the catalog names it: `trash`, `active` or `inactive`.
     *
     * @param array<string, mixed> $form
     */
    public static function statusOf(array $form): string
    {
        if (!empty($form['is_trash'])) {
            return 'trash';
        }

        return !isset($form['is_active']) || !empty($form['is_active']) ? 'active' : 'inactive';
    }

    /**
     * One value of a form or field, which Gravity Forms hands over as an
     * array or as an object.
     *
     * @param mixed $item
     * @return mixed
     */
    public static function value($item, string $key)
    {
        if (is_array($item)) {
            return $item[$key] ?? null;
        }

        if ($item instanceof \ArrayAccess) {
            return $item[$key] ?? null;
        }

        return is_object($item) && isset($item->{$key}) ? $item->{$key} : null;
    }
}
