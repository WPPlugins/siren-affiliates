<?php

namespace Siren\WordPress\Extensions\GravityForms\Adapters;

/**
 * Adapter for converting between Gravity Forms field IDs and composite external IDs.
 *
 * Since Gravity Forms field IDs are only unique within a form, we need to create
 * composite IDs in the format: form_id__field_id (e.g., "1__5" for form 1, field 5)
 */
class GravityFormsFieldIdAdapter
{
    /**
     * The separator used to join form ID and field ID
     */
    private const SEPARATOR = '__';

    /**
     * Create a composite external ID from form ID and field ID
     *
     * @param int|string $formId The Gravity Forms form ID
     * @param int|string $fieldId The field ID within the form
     * @return string The composite ID in format "formId__fieldId"
     */
    public function toString($formId, $fieldId): string
    {
        return $formId . self::SEPARATOR . $fieldId;
    }

    /**
     * Parse a composite external ID into form ID and field ID components
     *
     * @param string $externalId The composite ID in format "formId__fieldId"
     * @return array{formId: string, fieldId: string}|null Array with 'formId' and 'fieldId' keys, or null if invalid
     */
    public function toArray(string $externalId): ?array
    {
        $parts = explode(self::SEPARATOR, $externalId);

        if (count($parts) !== 2) {
            return null;
        }

        return [
            'formId' => $parts[0],
            'fieldId' => $parts[1]
        ];
    }
}
