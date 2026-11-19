<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Inbound\Core\Datastores\InboundConnectionRecord\Interfaces\InboundConnectionRecordDatastore;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Models\InboundConnectionRecord;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Organizations\Core\Models\Org;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Models\Property;
use Siren\Properties\Core\Services\PropertyService;

/**
 * Decides which Property a call that did not name one is about.
 *
 * Every inbound connection belongs to a Property. The old routes, and the code
 * that predates Properties, ask for "the org's Shopify connection". This
 * answers that for an organization where the answer is clear and refuses it
 * where it is not, so a call never lands on the wrong Property by guess.
 *
 * The order is the same for reading and for setting up:
 *
 * 1. The Property the request already named, through its webhook token or
 *    storefront key ({@see InboundPropertyContext}).
 * 2. The only Property that has a connection to the source.
 * 3. The only Property the organization has.
 *
 * Reading stops there and answers "none". Setting up goes on: an organization
 * with no Property gets one, named after the organization, so the first
 * integration it connects has somewhere to live. Several Properties and no
 * way to choose raises {@see PropertyRequiredException}.
 *
 * A member granted only some Properties never reaches the others. The
 * request's Property scope ({@see PropertyContextProvider::getReadScope()})
 * limits every choice here, and a Property outside it does not belong.
 */
class InboundPropertyResolver
{
    public function __construct(
        protected InboundPropertyContext $context,
        protected InboundConnectionRecordDatastore $records,
        protected PropertyService $properties,
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenant,
        protected ?PropertyContextProvider $scope = null
    ) {
    }

    /**
     * The Property to read a source's connection from, or null when there is none to read.
     *
     * @throws PropertyRequiredException When several Properties have the source and none is named.
     * @throws DatastoreErrorException
     */
    public function forRead(string $sourceSlug): ?int
    {
        $named = $this->context->propertyId();

        if ($named !== null) {
            return $named;
        }

        $with = $this->visible($this->propertyIdsWith($sourceSlug));

        if (count($with) === 1) {
            return $with[0];
        }

        if (count($with) > 1) {
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new PropertyRequiredException($with);
        }

        $all = $this->visible($this->propertyIds());

        return count($all) === 1 ? $all[0] : null;
    }

    /**
     * The Property to set a source up on.
     *
     * @throws PropertyRequiredException When the choice is the caller's to make.
     * @throws DatastoreErrorException
     */
    public function forSetup(string $sourceSlug): int
    {
        return $this->forSetupView($sourceSlug) ?? $this->createDefaultProperty()->getId();
    }

    /**
     * The Property a source's setup screen is for, chosen as {@see forSetup()}
     * chooses, without making anything. Null for an organization with no
     * Property yet, which gets one when setup starts.
     *
     * @throws PropertyRequiredException When the choice is the caller's to make.
     * @throws DatastoreErrorException
     */
    public function forSetupView(string $sourceSlug): ?int
    {
        $found = $this->forRead($sourceSlug);

        if ($found !== null) {
            return $found;
        }

        // A new Property is made only for an organization that has none. A
        // member who can reach none of the org's Properties is not given one.
        $all = $this->propertyIds();

        if ($all !== []) {
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new PropertyRequiredException($this->visible($all));
        }

        return null;
    }

    /**
     * The Properties that have a connection to a source, in id order.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    public function propertyIdsWith(string $sourceSlug): array
    {
        /** @var InboundConnectionRecord[] $rows */
        $rows = $this->records->andWhere([['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug]]);
        $ids = array_values(array_unique(array_map(fn(InboundConnectionRecord $row): int => $row->getPropertyId(), $rows)));
        sort($ids);

        return $ids;
    }

    /**
     * Whether a Property belongs to the current org, and the request may reach it.
     *
     * @throws DatastoreErrorException
     */
    public function belongs(int $propertyId): bool
    {
        return $this->visible([$propertyId]) !== [] && $this->properties->belongsToCurrentOrg($propertyId);
    }

    /**
     * The Properties of a list that the request's Property scope reaches. A
     * request with no scope, such as a webhook or background work, reaches all.
     *
     * @param int[] $propertyIds
     * @return int[]
     */
    protected function visible(array $propertyIds): array
    {
        $scope = $this->scope?->getReadScope();

        if ($scope === null) {
            return $propertyIds;
        }

        return array_values(array_filter($propertyIds, static fn(int $id): bool => in_array($id, $scope, true)));
    }

    /**
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function propertyIds(): array
    {
        return array_map(fn(Property $property): int => $property->getId(), $this->properties->all());
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function createDefaultProperty(): Property
    {
        $name = '';

        try {
            $org = $this->orgs->find($this->tenant->getOrgId());
            $name = $org instanceof Org ? trim($org->getName()) : '';
        } catch (RecordNotFoundException) {
            // An org that cannot be read still gets a Property, with the generic name.
        }

        return $this->properties->create($name !== '' ? $name : 'My property', '');
    }
}
