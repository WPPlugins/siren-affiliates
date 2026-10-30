<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * A recipe collaborator's `coupons` list, for the domain that keeps coupon
 * records to link. Each entry names a code, and may name its integration and
 * its store.
 */
final class RecipeCollaboratorCouponsRequested implements Event
{
    /**
     * @param list<array{code: string, integration: string|null, propertyId: int|null}> $coupons
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly array $coupons
    ) {
    }

    public static function getId(): string
    {
        return 'recipe_collaborator_coupons_requested';
    }
}
