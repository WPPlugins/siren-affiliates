<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

class GravityFormsFormService
{
    /**
     * Determine if a form has e-commerce fields (product, shipping, etc.).
     *
     * @param array $form
     *
     * @return bool
     */
    public function hasEcommerceFields(array $form): bool
    {
        if (!isset($form['fields']) || !is_array($form['fields'])) {
            return false;
        }

        $ecommerceTypes = ['product', 'shipping', 'total', 'price'];

        foreach ($form['fields'] as $field) {
            if (isset($field->type) && in_array($field->type, $ecommerceTypes, true)) {
                return true;
            }
        }

        return false;
    }
}
