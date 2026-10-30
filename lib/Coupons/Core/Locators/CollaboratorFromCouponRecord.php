<?php

namespace Siren\Coupons\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Coupons\Core\Interfaces\CouponMatchContext;
use Siren\Coupons\Core\Services\CouponMatcher;
use Siren\Engagements\Core\Interfaces\CouponCodeLocator;

/**
 * Finds the collaborator a coupon code credits through Siren's coupon
 * records ({@see CouponMatcher}), at the store the current use happened.
 *
 * It replaces the alias lookup wherever coupon records are kept. The order
 * is the one the alias scopes used: the store's own integration at its
 * Property, then the wider spellings carried over from older data.
 */
class CollaboratorFromCouponRecord implements CouponCodeLocator
{
    protected string $code = '';
    protected ?string $source = null;

    public function __construct(
        protected CouponMatcher $matcher,
        protected CouponMatchContext $context,
        protected CollaboratorDatastore $collaborators
    ) {
    }

    public function setAlias(string $alias, ?string $source = null): static
    {
        $this->code = $alias;
        $this->source = $source;

        return $this;
    }

    public function getCollaboratorId(): ?int
    {
        try {
            $holderId = $this->matcher->holderOf($this->code, $this->context->integration($this->source), $this->context->propertyId(), $this->context->inboundIntegrations());

            if ($holderId === null) {
                return null;
            }

            $collaborator = $this->collaborators->find($holderId);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }

        return $collaborator instanceof Collaborator ? $collaborator->getId() : null;
    }

    public static function getId(): string
    {
        return 'collaborator_from_coupon_record';
    }
}
