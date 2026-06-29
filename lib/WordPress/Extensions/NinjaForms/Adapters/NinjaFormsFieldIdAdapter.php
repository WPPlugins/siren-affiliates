<?php

namespace Siren\WordPress\Extensions\NinjaForms\Adapters;

/**
 * Adapter for converting between Ninja Forms identifiers and composite external IDs.
 *
 * Ninja Forms IDs (field IDs, submission IDs) are only unique within their own form,
 * so we build composite IDs in the format: form_id__id (e.g., "3__21" for form 3,
 * submission 21). Mirrors GravityFormsFieldIdAdapter.
 */
class NinjaFormsFieldIdAdapter
{
    /**
     * The separator used to join the form ID and the inner ID.
     */
    private const SEPARATOR = '__';

    /**
     * Create a composite external ID from a form ID and an inner ID.
     *
     * @param int|string $formId The Ninja Forms form ID.
     * @param int|string $id The ID unique within the form (field ID or submission ID).
     * @return string The composite ID in format "formId__id".
     */
    public function toString($formId, $id): string
    {
        return $formId . self::SEPARATOR . $id;
    }

    /**
     * Parse a composite external ID back into its form ID and inner ID components.
     *
     * @param string $externalId The composite ID in format "formId__id".
     * @return array{formId: string, id: string}|null Array with 'formId' and 'id' keys, or null if invalid.
     */
    public function toArray(string $externalId): ?array
    {
        $parts = explode(self::SEPARATOR, $externalId);

        if (count($parts) !== 2) {
            return null;
        }

        return [
            'formId' => $parts[0],
            'id' => $parts[1],
        ];
    }
}
