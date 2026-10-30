<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Coupons\Core\Interfaces\CouponMatchContext;
use Siren\Coupons\Core\Services\CouponMatcher;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Engagements\Core\Services\CouponCodeBinding;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The coupon panels' link field, over Siren's coupon records, wherever they
 * are kept. The panels call it as they always did. It reads who a store's
 * code credits through the coupon matcher, and links through the link
 * service, which records the store's coupon when Siren doesn't have it yet
 * and writes the alias second.
 *
 * Renames and deletes are the store's own facts, which its coupon events
 * report, so the record keeps its link through a rename, and a deleted
 * coupon keeps its link though it can't be used. A link for a renamed code
 * that reaches Siren before the store's rename is folded into the store's
 * coupon when the rename arrives.
 */
class RecordCouponCodeBinding extends CouponCodeBinding
{
    public function __construct(
        CollaboratorAliasesDatastore $aliases,
        CollaboratorDatastore $collaborators,
        protected CouponLinkService $links,
        protected CouponMatcher $matcher,
        protected CouponMatchContext $context
    ) {
        parent::__construct($aliases, $collaborators);
    }

    public function holderOf(string $source, string $code): ?Collaborator
    {
        $code = CouponAliasType::normalize($code);

        if ($code === '') {
            return null;
        }

        try {
            $holderId = $this->matcher->holderOf($code, strtolower(trim($source)), $this->store());

            if ($holderId === null) {
                return null;
            }

            $collaborator = $this->collaborators->find($holderId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $collaborator instanceof Collaborator ? $collaborator : null;
    }

    /**
     * @throws DatastoreErrorException
     */
    public function bind(string $source, string $code, ?int $collaboratorId, ?string $oldCode = null): bool
    {
        $code = CouponAliasType::normalize($code);

        if ($code === '') {
            return false;
        }

        if ($collaboratorId !== null) {
            try {
                $this->collaborators->find($collaboratorId);
            } catch (RecordNotFoundException $e) {
                // An unknown collaborator leaves the link as it was.
                return false;
            }
        }

        $oldCode = $oldCode === null ? null : CouponAliasType::normalize($oldCode);

        if ($oldCode !== null && $oldCode !== '' && $oldCode !== $code) {
            // The old name stops crediting anyone through its alias. The
            // record follows the store's rename.
            $this->free([$oldCode], CouponAliasType::forSource($source));
        }

        if ($this->holderOf($source, $code)?->getId() === $collaboratorId) {
            return false;
        }

        $this->links->linkAtStore($this->store(), $source, $code, null, $collaboratorId);

        return true;
    }

    /**
     * A store's deleted coupon keeps its link, though it can't be used. The
     * store's delete event marks it.
     */
    public function release(string $source, string $code): void
    {
    }

    /**
     * The store the panel belongs to: the install itself on WordPress.
     */
    protected function store(): int
    {
        return $this->context->propertyId() ?? Fields::EVERY_PROPERTY;
    }
}
