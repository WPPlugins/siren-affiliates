<?php

namespace Siren\WordPress\Integration\Traits;

trait ProvidesAdminFormAllowedHtml
{
    /**
     * Allowed HTML for wp_kses() when echoing rendered admin form templates.
     *
     * wp_kses_post() strips form controls, so the coupon/product collaborator
     * metabox templates (selects, hidden nonce inputs) need their own
     * allowlist: everything post content allows (which already covers the
     * table-row wrappers those templates emit), plus the form elements below.
     *
     * @return array<string, array<string, bool>>
     */
    protected function getAdminFormAllowedHtml(): array
    {
        $formElements = [
            'form' => [
                'action' => true,
                'method' => true,
                'id' => true,
                'class' => true,
            ],
            'input' => [
                'type' => true,
                'name' => true,
                'id' => true,
                'class' => true,
                'value' => true,
                'checked' => true,
                'placeholder' => true,
                'disabled' => true,
                'readonly' => true,
                'style' => true,
                'data-*' => true,
            ],
            'select' => [
                'name' => true,
                'id' => true,
                'class' => true,
                'multiple' => true,
                'disabled' => true,
                'style' => true,
                'data-*' => true,
            ],
            'option' => [
                'value' => true,
                'selected' => true,
                'disabled' => true,
            ],
            'optgroup' => [
                'label' => true,
                'disabled' => true,
            ],
            'textarea' => [
                'name' => true,
                'id' => true,
                'class' => true,
                'rows' => true,
                'cols' => true,
                'placeholder' => true,
                'disabled' => true,
                'readonly' => true,
            ],
            'button' => [
                'type' => true,
                'name' => true,
                'id' => true,
                'class' => true,
                'value' => true,
                'disabled' => true,
                'data-*' => true,
            ],
            'label' => [
                'for' => true,
                'class' => true,
            ],
        ];

        return array_merge(wp_kses_allowed_html('post'), $formElements);
    }
}
