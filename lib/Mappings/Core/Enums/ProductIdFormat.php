<?php

namespace Siren\Mappings\Core\Enums;

use Siren\Mappings\Core\Models\Mapping;

/**
 * The shape of a platform's product ids, which is what a product owner is
 * keyed by.
 *
 * Each platform says which shape its ids have, and nothing else decides it:
 * WooCommerce, Easy Digital Downloads, North Commerce, LifterLMS, LearnDash
 * and Shopify number their products, Gravity Forms names a product field by
 * its form and field, and Stripe names them with text such as
 * `prod_NWjs8kKbJWmuuc`, or any id the merchant chose.
 */
enum ProductIdFormat: string
{
    /** A whole number of 1 or more, such as `77`. */
    case WholeNumber = 'whole-number';

    /**
     * A form's product field, as the form's number and the field's number
     * joined by two underscores, such as `3__5` for field 5 of form 3.
     */
    case FormField = 'form-field';

    /** Any text up to the length a mapping keeps. */
    case Text = 'text';

    /**
     * Whether an id has this shape. An empty id, or one longer than a
     * mapping keeps, never does.
     */
    public function accepts(string $productId): bool
    {
        if ($productId === '' || strlen($productId) > Mapping::EXTERNAL_ID_MAX_LENGTH) {
            return false;
        }

        return match ($this) {
            self::WholeNumber => preg_match('/^[1-9][0-9]*$/', $productId) === 1,
            self::FormField => preg_match('/^[1-9][0-9]*__[1-9][0-9]*$/', $productId) === 1,
            self::Text => trim($productId) === $productId,
        };
    }
}
