<?php

namespace Siren\Programs\Service\Rest\Services;

use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Validations\Core\IsBoolean;

/**
 * The sale rule fields of the program and distributor create and update
 * routes: one boolean per registered rule, named by its id.
 *
 * Left out, a field changes nothing: a create takes the rule's default and
 * an update keeps what was saved. Anything but true or false, null
 * included, is refused with a 400 naming the field, before anything is
 * written.
 */
final class SaleRuleFields
{
    /**
     * @return array<string, ValidationSet>
     */
    public static function validations(?SaleRuleProvider $rules): array
    {
        if ($rules === null) {
            return [];
        }

        $fields = [];

        foreach ($rules->getKeys() as $id) {
            $fields[$id] = (new ValidationSet())->addValidation(fn() => new IsBoolean());
        }

        return $fields;
    }
}
