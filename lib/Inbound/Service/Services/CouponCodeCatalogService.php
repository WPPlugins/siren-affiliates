<?php

namespace Siren\Inbound\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Events\CouponCodeAssigned;
use Siren\Properties\Core\Events\CouponCodeUnassigned;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\PropertyIntegrations;
use Siren\Properties\Core\Models\Property;

/**
 * The coupon codes bound to collaborators in an organization, for the Coupon
 * codes screen.
 *
 * A coupon code belongs to the integration that made it, on one Property, and
 * Siren owns only the alias that ties the code to a collaborator. Every
 * integration keeps that alias the same way, `coupon@source:{integration}@property:{N}`
 * ({@see CouponAliasType}): a Shopify discount code, a Stripe promotion code,
 * and a coupon on a connected WordPress site's WooCommerce, Easy Digital
 * Downloads, LifterLMS or North Commerce alike. This screen adds, changes and
 * removes any of them. A connected site's coupon panel reads and writes the
 * same row, through Cloud, so a change on either side shows on the other.
 * Siren never creates, changes or deletes the coupon itself.
 *
 * A code may credit any collaborator in the organization, on every
 * integration and Property. Who earns from it is still up to the programs
 * that run on the Property and the collaborator's enrollment in them.
 *
 * Older rows keep older spellings until the boot-time move renames them, and
 * are listed too, so they can be changed or removed: a connected site's
 * `coupon@property:5` (its platform not yet known), a source's
 * `coupon@source:shopify` from before Properties, and a plain `coupon`,
 * which counts for every Property and integration. Saving one under a
 * Property and an integration replaces it.
 *
 * A member limited to some Properties sees the codes of those and the codes
 * that name no Property, and changes only the codes of those. Changing a code
 * that names no Property is left to members with no limit. Scoped to the current
 * organization by the alias table.
 *
 * A code that changes hands is announced after the write: the collaborator
 * who lost it ({@see CouponCodeUnassigned}) and the one who gained it
 * ({@see CouponCodeAssigned}), so it shows in their activity and their
 * Property's.
 */
class CouponCodeCatalogService
{
    /** The alias type a coupon code is kept under, as on WordPress. */
    public const TYPE = CouponAliasType::TYPE;

    /** The most codes one read lists. */
    public const MAX_LISTED = 1000;

    /** A filter value for codes that name no Property, or no integration. */
    public const NONE = 'none';

    /** The most collaborators a search matches codes for. */
    protected const SEARCH_COLLABORATORS = 200;

    public function __construct(
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorDatastore $collaborators,
        protected PropertyDatastore $properties,
        protected InboundSourceProviderService $sources,
        protected ?PropertyIntegrations $integrations = null,
        protected ?ConnectedSiteCouponPlatforms $platforms = null,
        protected ?PropertyContextProvider $scope = null,
        protected ?EventStrategy $events = null
    ) {
    }

    /**
     * A code as the shopper uses it, as Siren keeps it: trimmed and upper-cased, as WordPress keeps a coupon code.
     */
    public static function normalize(string $code): string
    {
        return CouponAliasType::normalize($code);
    }

    /**
     * The name a merchant knows an integration by.
     */
    public static function labelFor(string $slug): string
    {
        return CouponAliasType::WORDPRESS_PLATFORMS[$slug] ?? ProductOwnerCatalogService::labelFor($slug);
    }

    /**
     * Every integration a code can be bound for: the organization's inbound
     * sources, then the WordPress platforms a connected site can run.
     *
     * @return list<array{slug: string, label: string}>
     */
    public function stores(): array
    {
        return array_values(array_map(fn(string $slug): array => ['slug' => $slug, 'label' => self::labelFor($slug)], $this->storeSlugs()));
    }

    /**
     * @return string[]
     */
    public function storeSlugs(): array
    {
        $inbound = array_values(array_filter(
            array_map('strval', $this->sources->getSlugs()),
            fn(string $slug): bool => $slug !== '' && !CouponAliasType::isWordPressPlatform($slug)
        ));
        sort($inbound);

        return [...$inbound, ...array_keys(CouponAliasType::WORDPRESS_PLATFORMS)];
    }

    /**
     * Whether an integration key names a WordPress platform, which only a
     * connected site's Property runs.
     */
    public static function isWordPressPlatform(string $store): bool
    {
        return CouponAliasType::isWordPressPlatform($store);
    }

    /**
     * The Properties a code can be bound on, each with the integrations it
     * runs, for the add and edit dialog. An inbound source is listed where it
     * is connected, and a connected WordPress site lists the platforms Cloud
     * knows it runs, or every WordPress platform when it knows of none.
     *
     * @return list<array{id: int, name: string, integrations: list<array{slug: string, label: string, kind: string}>}>
     * @throws DatastoreErrorException
     */
    public function properties(): array
    {
        $properties = array_values(array_filter(
            $this->allProperties(),
            fn(Property $property): bool => $this->reaches($property->getId())
        ));
        $ids = array_map(fn(Property $property): int => $property->getId(), $properties);
        $integrations = $ids === [] || $this->integrations === null ? [] : $this->integrations->forProperties($ids);
        $listed = [];

        foreach ($properties as $property) {
            $choices = [];

            foreach ($integrations[$property->getId()] ?? [] as $integration) {
                if ($integration['kind'] === 'connector') {
                    foreach ($this->platforms?->choicesFor($property->getId()) ?? array_keys(CouponAliasType::WORDPRESS_PLATFORMS) as $platform) {
                        $choices[$platform] = ['slug' => $platform, 'label' => self::labelFor($platform), 'kind' => 'wordpress'];
                    }

                    continue;
                }

                $slug = $integration['source'];

                if ($slug !== '' && preg_match(CouponAliasType::SOURCE_PATTERN, $slug) === 1) {
                    $choices[$slug] = ['slug' => $slug, 'label' => self::labelFor($slug), 'kind' => 'inbound'];
                }
            }

            $listed[] = ['id' => $property->getId(), 'name' => self::nameOf($property), 'integrations' => array_values($choices)];
        }

        return $listed;
    }

    /**
     * The integrations a code can be bound for on one Property.
     *
     * @return string[]
     * @throws DatastoreErrorException
     */
    public function integrationsOn(int $propertyId): array
    {
        foreach ($this->properties() as $property) {
            if ($property['id'] === $propertyId) {
                return array_column($property['integrations'], 'slug');
            }
        }

        return [];
    }

    /**
     * Whether the request may see and change the codes of a Property, or with
     * null, the codes that name none. A member limited to some Properties
     * reaches only those. A request with no scope reaches all.
     */
    public function reaches(?int $propertyId): bool
    {
        $scope = $this->scope?->getReadScope();

        if ($scope === null) {
            return true;
        }

        return $propertyId !== null && in_array($propertyId, $scope, true);
    }

    /**
     * Every coupon code bound in the organization, newest first.
     *
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    public function codes(): array
    {
        return $this->list()['codes'];
    }

    /**
     * One page of the codes the request reaches, newest first, and how many
     * there are in all.
     *
     * @param int|string|null $propertyId A Property's id, {@see NONE} for codes that name none, or null for any.
     * @param string|null $integration An integration key, {@see NONE} for codes that name none, or null for any.
     * @param string $search Matches the code, or its collaborator's name or email.
     * @param int|null $page The page, from 1, or null for the first {@see MAX_LISTED}.
     * @return array{codes: list<array<string, mixed>>, total: int}
     * @throws DatastoreErrorException
     */
    public function list(int|string|null $propertyId = null, ?string $integration = null, string $search = '', ?int $page = null, int $perPage = 25): array
    {
        $conditions = $this->filters($propertyId, $integration, trim($search));

        if ($conditions === null) {
            return ['codes' => [], 'total' => 0];
        }

        $perPage = $page === null ? self::MAX_LISTED : max(1, min($perPage, self::MAX_LISTED));
        $offset = $page === null || $page <= 1 ? null : ($page - 1) * $perPage;

        return [
            'codes' => $this->describe($this->aliases->where($conditions, $perPage, $offset, 'dateIssued', 'DESC')),
            'total' => $this->aliases->countWhere($conditions),
        ];
    }

    /**
     * One integration's code on a Property, or null when nobody holds it.
     *
     * @return array<string, mixed>|null
     * @throws DatastoreErrorException
     */
    public function code(string $code, string $store, ?int $propertyId = null): ?array
    {
        return $this->describe($this->held(self::normalize($code), CouponAliasType::forSource($store, $propertyId)))[0] ?? null;
    }

    /**
     * Binds an integration's code on a Property to a collaborator, replacing
     * whoever held it there.
     *
     * The alias is freed and written again, as the coupon panels on a
     * WordPress site do. A WordPress platform's code also frees the same code
     * under the site's older spelling, `coupon@property:5`, as the site's own
     * panel does when it saves the coupon. The same code under another
     * integration or Property is left as it is.
     *
     * When the binding replaces another row, as when a code is edited into
     * another Property, integration or spelling, that row is freed too.
     *
     * @param array{code: string, type: string}|null $replaces The row being edited, when it is another one.
     * @throws DuplicateEntryException When another request bound it at the same moment.
     * @throws DatastoreErrorException
     */
    public function bind(string $code, string $store, int $collaboratorId, ?int $propertyId = null, ?array $replaces = null): void
    {
        $code = self::normalize($code);
        $type = CouponAliasType::forSource($store, $propertyId);
        $olderSpelling = $propertyId !== null && self::isWordPressPlatform($store) ? ForwardedBinding::qualify(self::TYPE, $propertyId) : null;
        // Who held this binding, under its own type or the site's older spelling.
        $holders = $this->holdersOf($code, $type);

        if ($olderSpelling !== null) {
            $holders = self::merged($holders, $this->holdersOf($code, $olderSpelling));
        }

        $replaced = null;

        if ($replaces !== null && ($replaces['type'] !== $type || self::normalize($replaces['code']) !== $code)) {
            $replaced = ['code' => self::normalize($replaces['code']), 'type' => $replaces['type']];
            $replaced['holders'] = $this->holdersOf($replaced['code'], $replaced['type']);
            $this->free($replaced['code'], $replaced['type']);
        }

        $this->free($code, $type);

        if ($olderSpelling !== null) {
            $this->free($code, $olderSpelling);
        }

        $this->aliases->create([
            'code' => $code,
            'type' => $type,
            'collaboratorId' => $collaboratorId,
        ]);

        $events = $this->events;

        if ($events === null) {
            return;
        }

        if ($replaced !== null) {
            $replacedSource = CouponAliasType::sourceOf($replaced['type']);
            $sameBinding = $replaced['code'] === $code
                && CouponAliasType::propertyOf($replaced['type']) === $propertyId
                && ($replacedSource === null || $replacedSource === $store);

            if ($sameBinding) {
                // Another spelling of this very binding: its holder held this code.
                $holders = self::merged($holders, $replaced['holders']);
            } else {
                $this->announceFreed($replaced['code'], $replaced['type'], $replaced['holders']);
            }
        }

        $this->announceFreed($code, $type, array_values(array_diff($holders, [$collaboratorId])));

        if (!in_array($collaboratorId, $holders, true)) {
            $events->broadcast(new CouponCodeAssigned($code, $store, $collaboratorId, $propertyId, self::labelFor($store)));
        }
    }

    /**
     * Frees an integration's code on a Property. Freeing a code nobody holds is not an error.
     *
     * @throws DatastoreErrorException
     */
    public function unbind(string $code, string $store, ?int $propertyId = null): void
    {
        $this->unbindType($code, CouponAliasType::forSource($store, $propertyId));
    }

    /**
     * Frees a code under the exact type it is listed with, such as an older
     * `coupon@property:5` or an org-wide `coupon`.
     *
     * @throws DatastoreErrorException
     */
    public function unbindType(string $code, string $type): void
    {
        $code = self::normalize($code);
        $holders = $this->holdersOf($code, $type);

        $this->free($code, $type);
        $this->announceFreed($code, $type, $holders);
    }

    /**
     * Announces that each collaborator lost a code ({@see CouponCodeUnassigned}).
     * A code under an older spelling names no integration, so it has no note.
     *
     * @param list<int> $holders
     */
    protected function announceFreed(string $code, string $type, array $holders): void
    {
        $source = CouponAliasType::sourceOf($type);

        if ($this->events === null || $source === null) {
            return;
        }

        foreach ($holders as $holder) {
            $this->events->broadcast(new CouponCodeUnassigned($code, $source, $holder, CouponAliasType::propertyOf($type), self::labelFor($source)));
        }
    }

    /**
     * @param list<int> $first
     * @param list<int> $second
     * @return list<int>
     */
    protected static function merged(array $first, array $second): array
    {
        return array_values(array_unique([...$first, ...$second]));
    }

    /**
     * The collaborators who hold a code under one type, read only when
     * someone listens for the change.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function holdersOf(string $code, string $type): array
    {
        if ($this->events === null) {
            return [];
        }

        return array_values(array_unique(array_map(
            static fn(Alias $alias): int => $alias->getCollaboratorId(),
            $this->held($code, $type)
        )));
    }

    /**
     * Whether a type a request names is a coupon type the request may change:
     * one of the coupon spellings, on a Property it reaches.
     */
    public function isChangeableType(string $type): bool
    {
        return CouponAliasType::isCoupon($type) && $this->reaches(CouponAliasType::propertyOf($type));
    }

    /**
     * The conditions for a list, or null when they can match nothing.
     *
     * @param int|string|null $propertyId
     * @return array<int, array{type: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>|null
     * @throws DatastoreErrorException
     */
    protected function filters(int|string|null $propertyId, ?string $integration, string $search): ?array
    {
        $type = 'type';
        $prefix = self::TYPE . CouponAliasType::SOURCE_SEPARATOR;
        $conditions = [ForwardedBinding::anyNamespaceGroup($type, self::TYPE)];

        if ($propertyId === self::NONE) {
            $conditions[] = ['type' => 'AND', 'clauses' => [['column' => $type, 'operator' => 'NOT LIKE', 'value' => '%' . ForwardedBinding::PROPERTY_SEPARATOR . '%']]];
        } elseif ($propertyId !== null) {
            $propertyId = (int) $propertyId;

            if (!$this->reaches($propertyId)) {
                return null;
            }

            $conditions[] = ['type' => 'OR', 'clauses' => [
                ['column' => $type, 'operator' => '=', 'value' => ForwardedBinding::qualify(self::TYPE, $propertyId)],
                ['column' => $type, 'operator' => 'LIKE', 'value' => $prefix . '%' . ForwardedBinding::PROPERTY_SEPARATOR . $propertyId],
            ]];
        } else {
            $reach = $this->scope?->getReadScope();

            if ($reach !== null) {
                // The Properties the member may reach, and the codes that name none.
                $conditions[] = ['type' => 'OR', 'clauses' => [
                    ['column' => $type, 'operator' => 'NOT LIKE', 'value' => '%' . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
                    ...array_map(
                        fn(int $id): array => ['column' => $type, 'operator' => 'LIKE', 'value' => '%' . ForwardedBinding::PROPERTY_SEPARATOR . $id],
                        $reach
                    ),
                ]];
            }
        }

        if ($integration === self::NONE) {
            $conditions[] = ['type' => 'OR', 'clauses' => [
                ['column' => $type, 'operator' => '=', 'value' => self::TYPE],
                ['column' => $type, 'operator' => 'LIKE', 'value' => self::TYPE . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
            ]];
        } elseif ($integration !== null && $integration !== '') {
            if (preg_match(CouponAliasType::SOURCE_PATTERN, $integration) !== 1) {
                return null;
            }

            $conditions[] = ForwardedBinding::anyPropertyGroup($type, CouponAliasType::forSource($integration));
        }

        if ($search !== '') {
            $needle = '%' . addcslashes($search, '%_\\') . '%';
            $clauses = [['column' => 'code', 'operator' => 'LIKE', 'value' => $needle]];
            $holders = $this->collaboratorsMatching($needle);

            if ($holders !== []) {
                $clauses[] = ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $holders];
            }

            $conditions[] = ['type' => 'OR', 'clauses' => $clauses];
        }

        return $conditions;
    }

    /**
     * The collaborators whose name or email matches a search.
     *
     * @return int[]
     * @throws DatastoreErrorException
     */
    protected function collaboratorsMatching(string $needle): array
    {
        $found = $this->collaborators->where([[
            'type' => 'OR',
            'clauses' => [
                ['column' => 'fullName', 'operator' => 'LIKE', 'value' => $needle],
                ['column' => 'nickname', 'operator' => 'LIKE', 'value' => $needle],
                ['column' => 'email', 'operator' => 'LIKE', 'value' => $needle],
            ],
        ]], self::SEARCH_COLLABORATORS);

        return self::idsOf($found);
    }

    /**
     * @param array<int, mixed> $collaborators
     * @return int[]
     */
    protected static function idsOf(array $collaborators): array
    {
        $ids = [];

        foreach ($collaborators as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $ids[] = $collaborator->getId();
            }
        }

        return $ids;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function free(string $code, string $type): void
    {
        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->aliases->deleteWhere([
            ['column' => 'code', 'operator' => '=', 'value' => $code],
            ['column' => 'type', 'operator' => '=', 'value' => $type],
        ]);
    }

    /**
     * The alias that holds a code under one type.
     *
     * @return Alias[]
     * @throws DatastoreErrorException
     */
    protected function held(string $code, string $type): array
    {
        return array_values(array_filter(
            $this->aliases->where([
                ['type' => 'AND', 'clauses' => [
                    ['column' => 'code', 'operator' => '=', 'value' => $code],
                    ['column' => 'type', 'operator' => '=', 'value' => $type],
                ]],
            ], 1),
            fn($alias): bool => $alias instanceof Alias
        ));
    }

    /**
     * @param array<int, mixed> $aliases
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function describe(array $aliases): array
    {
        $aliases = array_values(array_filter($aliases, fn($alias): bool => $alias instanceof Alias));
        $collaborators = $this->collaboratorsById(array_map(fn(Alias $alias): int => $alias->getCollaboratorId(), $aliases));
        $names = $this->propertyNamesById(array_values(array_filter(
            array_map(fn(Alias $alias): ?int => CouponAliasType::propertyOf($alias->getType()), $aliases)
        )));

        return array_map(function (Alias $alias) use ($collaborators, $names): array {
            $type = $alias->getType();
            $propertyId = CouponAliasType::propertyOf($type);
            $store = CouponAliasType::sourceOf($type);
            $collaborator = $collaborators[$alias->getCollaboratorId()] ?? null;
            $property = $propertyId === null ? null : ['id' => $propertyId, 'name' => $names[$propertyId] ?? 'Property #' . $propertyId];

            return [
                // What tells this row apart from every other: its type and its code.
                'key' => $type . '|' . $alias->getCode(),
                'code' => $alias->getCode(),
                'type' => $type,
                // The integration the code belongs to, or null for an older code that names none.
                'store' => $store,
                'collaborator' => $collaborator === null ? null : $this->describeCollaborator($collaborator),
                // The Property the code belongs to, or null for one that names none.
                'propertyId' => $propertyId,
                'property' => $property,
                'source' => $store !== null ? self::labelFor($store) : ($propertyId !== null ? 'Any WordPress integration' : 'Every integration'),
                // `integration`: bound for an integration on a Property. `site`: a connected site's older code, whose
                // platform is not known. `source`: an integration's code from before Properties. `everywhere`: an org-wide code.
                'scope' => match (true) {
                    $store !== null && $propertyId !== null => 'integration',
                    $store !== null => 'source',
                    $propertyId !== null => 'site',
                    default => 'everywhere',
                },
                'editable' => true,
                'dateIssued' => $alias->getIssuedDate()->format(DATE_ATOM),
            ];
        }, $aliases);
    }

    /**
     * @param int[] $ids
     * @return array<int, Collaborator>
     * @throws DatastoreErrorException
     */
    protected function collaboratorsById(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn(int $id): bool => $id > 0)));
        $found = [];

        foreach ($ids === [] ? [] : $this->collaborators->findMultiple($ids) as $collaborator) {
            if ($collaborator instanceof Collaborator) {
                $found[$collaborator->getId()] = $collaborator;
            }
        }

        return $found;
    }

    /**
     * Property names by id.
     *
     * @param int[] $ids
     * @return array<int, string>
     * @throws DatastoreErrorException
     */
    protected function propertyNamesById(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $names = [];

        foreach ($ids === [] ? [] : $this->properties->findMultiple($ids) as $property) {
            if ($property instanceof Property) {
                $names[$property->getId()] = self::nameOf($property);
            }
        }

        return $names;
    }

    /**
     * Every Property of the organization, in id order.
     *
     * @return list<Property>
     * @throws DatastoreErrorException
     */
    protected function allProperties(): array
    {
        return self::propertiesIn($this->properties->andWhere([], self::MAX_LISTED));
    }

    /**
     * @param array<int, mixed> $records
     * @return list<Property>
     */
    protected static function propertiesIn(array $records): array
    {
        $properties = [];

        foreach ($records as $record) {
            if ($record instanceof Property) {
                $properties[] = $record;
            }
        }

        usort($properties, fn(Property $a, Property $b): int => $a->getId() <=> $b->getId());

        return $properties;
    }

    /**
     * What a merchant calls a Property: its name, or its site address when it has none.
     */
    protected static function nameOf(Property $property): string
    {
        $name = trim($property->getName());

        return $name !== '' ? $name : $property->getSiteUrl();
    }

    /**
     * @return array{id: int, name: string, email: string|null, status: string|null}
     */
    protected function describeCollaborator(Collaborator $collaborator): array
    {
        $name = trim((string) $collaborator->getFullName());

        return [
            'id' => $collaborator->getId(),
            'name' => $name !== '' ? $name : (string) ($collaborator->getEmail() ?? ('Collaborator #' . $collaborator->getId())),
            'email' => $collaborator->getEmail(),
            'status' => $collaborator->getStatus(),
        ];
    }
}
