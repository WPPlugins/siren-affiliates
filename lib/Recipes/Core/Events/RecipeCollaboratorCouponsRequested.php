<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * A recipe collaborator's `coupons` list, for the domain that keeps coupon
 * records to link. Each entry names a code, and may name its integration and
 * its store.
 *
 * A code that can't be linked, such as one another collaborator holds, is
 * left as it is and noted through {@see refuse()}, so the import's result
 * shows it on the collaborator.
 */
final class RecipeCollaboratorCouponsRequested implements Event
{
    /** @var \ArrayObject<int, string> */
    private readonly \ArrayObject $refusals;

    /**
     * @param list<array{code: string, integration: string|null, propertyId: int|null}> $coupons
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly array $coupons
    ) {
        /** @var \ArrayObject<int, string> $refusals */
        $refusals = new \ArrayObject();
        $this->refusals = $refusals;
    }

    /**
     * Notes that a code was not linked, in words a merchant reads.
     */
    public function refuse(string $reason): void
    {
        $this->refusals[] = $reason;
    }

    /**
     * @return list<string>
     */
    public function getRefusals(): array
    {
        return array_values($this->refusals->getArrayCopy());
    }

    public static function getId(): string
    {
        return 'recipe_collaborator_coupons_requested';
    }
}
