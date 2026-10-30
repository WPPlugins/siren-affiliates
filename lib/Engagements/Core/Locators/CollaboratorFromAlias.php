<?php

namespace Siren\Engagements\Core\Locators;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Engagements\Core\Interfaces\CouponCodeLocator;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Interfaces\CouponAliasScope;

/**
 * Finds the collaborator a coupon code belongs to, through the code's coupon
 * alias under the types the scope allows ({@see CouponAliasScope}) for the
 * integration the coupon use came from.
 */
class CollaboratorFromAlias implements CouponCodeLocator
{
    protected string $alias;
    protected ?string $source = null;
    protected CollaboratorDatastore $collaborators;
    protected CollaboratorAliasesDatastore $collaboratorAliases;
    protected CouponAliasScope $scope;

    public function __construct(CollaboratorAliasesDatastore $collaboratorAliases, CollaboratorDatastore $collaborators, CouponAliasScope $scope)
    {
        $this->collaboratorAliases = $collaboratorAliases;
        $this->collaborators = $collaborators;
        $this->scope = $scope;
    }

    /**
     * @param string $alias The coupon code.
     * @param string|null $source The integration the coupon use came from, such as `wc` or `shopify`, or null when unknown.
     * @return $this
     */
    public function setAlias(string $alias, ?string $source = null): static
    {
        $this->alias = $alias;
        $this->source = $source;

        return $this;
    }

    protected function locateCollaborator(): ?Collaborator
    {
        try {
            $alias = $this->findAlias();

            if ($alias === null) {
                return null;
            }

            /** @var Collaborator $collaborator */
            $collaborator = $this->collaborators->find($alias->getCollaboratorId());

            return $collaborator;
        } catch (RecordNotFoundException $e) {
            return null;
        }
    }

    /**
     * The code's coupon alias, under the first type the scope names that
     * holds it, or in every namespace when the scope names none.
     *
     * @throws RecordNotFoundException When no alias in any namespace holds the code.
     */
    protected function findAlias(): ?Alias
    {
        $types = $this->scope->getCouponAliasTypes($this->source);

        if ($types === null) {
            return $this->collaboratorAliases->getAliasByCode($this->alias, 'coupon');
        }

        foreach ($types as $type) {
            $found = $this->collaboratorAliases->andWhere([
                ['column' => 'code', 'operator' => '=', 'value' => $this->alias],
                ['column' => 'type', 'operator' => '=', 'value' => $type],
            ], 1, null, 'dateIssued', 'DESC');
            $alias = $found[0] ?? null;

            if ($alias instanceof Alias) {
                return $alias;
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorId(): ?int
    {
        $collaborator = $this->locateCollaborator();

        if ($collaborator) {
            return $collaborator->getId();
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'collaborator_from_alias';
    }
}