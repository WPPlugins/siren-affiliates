<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Models\RecipeCollaboratorCoupons;

/**
 * Asks the domain that keeps coupon records for each collaborator's coupon
 * codes, for the `coupons` list of a recipe export.
 */
final class RecipeCollaboratorCouponsExportRequested implements Event
{
    private readonly RecipeCollaboratorCoupons $coupons;

    public function __construct()
    {
        $this->coupons = new RecipeCollaboratorCoupons();
    }

    public function getCoupons(): RecipeCollaboratorCoupons
    {
        return $this->coupons;
    }

    public static function getId(): string
    {
        return 'recipe_collaborator_coupons_export_requested';
    }
}
