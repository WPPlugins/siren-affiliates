<?php

namespace Siren\Engagements\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Reads and writes which collaborator a coupon code credits, for the coupon
 * panel on each WordPress platform's coupon screen.
 *
 * Every panel binds its own platform's coupon the same way: the code under
 * that platform's coupon type, `coupon@source:wc` for a WooCommerce coupon
 * ({@see CouponAliasType}). On a store that runs Siren itself that is the
 * row. On a site connected to Siren Cloud the alias datastore is Cloud's, and
 * Cloud adds the site's Property, so the panel and Cloud's Coupon codes screen
 * read and write the same row, `coupon@source:wc@property:5`.
 *
 * A code bound before codes named their platform sits under the plain
 * `coupon` type. The panel still shows it, and saving the coupon moves it to
 * the platform's type. On a connected site, freeing the plain type frees only
 * the site's own row, never an org-wide code Cloud keeps.
 *
 * Datastore only, so every panel's create, change, clear, rename and delete
 * behaves the same and is tested in one place.
 */
class CouponCodeBinding
{
    /** How many rows one read takes: a code's own row, and its neighbours in other namespaces. */
    protected const READ_LIMIT = 20;

    public function __construct(
        protected CollaboratorAliasesDatastore $aliases,
        protected CollaboratorDatastore $collaborators
    ) {
    }

    /**
     * The collaborator a platform's coupon code credits, or null for none.
     *
     * @param string $source The platform, such as `wc`.
     * @throws DatastoreErrorException
     */
    public function holderOf(string $source, string $code): ?Collaborator
    {
        $code = CouponAliasType::normalize($code);

        if ($code === '') {
            return null;
        }

        return $this->read(function () use ($source, $code): ?Collaborator {
            foreach ([CouponAliasType::forSource($source), CouponAliasType::TYPE] as $type) {
                $alias = $this->held($code, $type);

                if ($alias === null) {
                    continue;
                }

                try {
                    $collaborator = $this->collaborators->find($alias->getCollaboratorId());
                } catch (RecordNotFoundException $e) {
                    return null;
                }

                return $collaborator instanceof Collaborator ? $collaborator : null;
            }

            return null;
        });
    }

    /**
     * The newest alias that holds a code under exactly this type. Siren Cloud
     * answers a connected site's `coupon` with every coupon namespace the
     * site may read, so the type is checked here too.
     *
     * @throws DatastoreErrorException
     */
    protected function held(string $code, string $type): ?Alias
    {
        $found = $this->aliases->andWhere([
            ['column' => 'code', 'operator' => '=', 'value' => $code],
            ['column' => 'type', 'operator' => '=', 'value' => $type],
        ], self::READ_LIMIT, null, 'dateIssued', 'DESC');

        return self::firstOfType($found, $type);
    }

    /**
     * @param array<int, mixed> $aliases
     */
    protected static function firstOfType(array $aliases, string $type): ?Alias
    {
        foreach ($aliases as $alias) {
            if ($alias instanceof Alias && $alias->getType() === $type) {
                return $alias;
            }
        }

        return null;
    }

    /**
     * Points a platform's coupon code at a collaborator, or clears it.
     *
     * - A collaborator id that exists replaces whoever held the code.
     * - Null clears the code ("unassign").
     * - An id no collaborator has leaves everything as it was, so a lookup
     *   miss never wipes a binding that worked.
     * - An old code, when the coupon was renamed, is freed too, after the new
     *   code is bound, so the old name stops crediting anyone.
     *
     * @param string $source The platform, such as `wc`.
     * @return bool Whether anything was written.
     * @throws DatastoreErrorException
     */
    public function bind(string $source, string $code, ?int $collaboratorId, ?string $oldCode = null): bool
    {
        $code = CouponAliasType::normalize($code);

        if ($code === '') {
            return false;
        }

        $collaborator = null;

        if ($collaboratorId !== null) {
            try {
                $collaborator = $this->collaborators->find($collaboratorId);
            } catch (RecordNotFoundException $e) {
                return false;
            }

            if (!$collaborator instanceof Collaborator) {
                return false;
            }
        }

        $codes = array_values(array_unique(array_filter([$code, CouponAliasType::normalize((string) $oldCode)])));

        if (count($codes) === 1 && $this->alreadyBound($source, $code, $collaborator)) {
            // Saving a coupon whose code already credits the same collaborator
            // writes nothing, so Siren Cloud's activity shows no change.
            return false;
        }

        $this->free([$code], CouponAliasType::forSource($source));
        // The same coupon, bound before codes named their platform.
        $this->free([$code], CouponAliasType::TYPE);

        if ($collaborator !== null) {
            $this->aliases->create([
                'code' => $code,
                'type' => CouponAliasType::forSource($source),
                'collaboratorId' => $collaborator->getId(),
            ]);
        }

        // A renamed coupon's old code is freed only once the new one is
        // bound. On a connected site, Siren Cloud lets the store keep a
        // holder it named before only while it still names them, so the
        // holder moves to the new code before the old one lets them go.
        $old = array_values(array_diff($codes, [$code]));
        $this->free($old, CouponAliasType::forSource($source));
        $this->free($old, CouponAliasType::TYPE);

        return true;
    }

    /**
     * Whether a code is already bound as a save would bind it: under its
     * platform's type to this collaborator, or to nobody when it is cleared,
     * with nothing left under the older plain type.
     *
     * @throws DatastoreErrorException
     */
    protected function alreadyBound(string $source, string $code, ?Collaborator $collaborator): bool
    {
        return $this->read(function () use ($source, $code, $collaborator): bool {
            if ($this->held($code, CouponAliasType::TYPE) !== null) {
                return false;
            }

            $current = $this->held($code, CouponAliasType::forSource($source));

            if ($collaborator === null) {
                return $current === null;
            }

            return $current !== null && $current->getCollaboratorId() === $collaborator->getId();
        });
    }

    /**
     * Frees a platform's coupon code, as when the coupon is deleted.
     *
     * @throws DatastoreErrorException
     */
    public function release(string $source, string $code): void
    {
        $this->bind($source, $code, null);
    }

    /**
     * Runs a read. A site connected to Siren Cloud reads Cloud again here,
     * past its record cache, so the panel never shows, and saves back, a
     * holder Cloud's screen has since changed.
     *
     * @template T
     * @param callable(): T $read
     * @return T
     */
    protected function read(callable $read): mixed
    {
        return $read();
    }

    /**
     * @param string[] $codes
     * @throws DatastoreErrorException
     */
    protected function free(array $codes, string $type): void
    {
        if ($codes === []) {
            return;
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
        $this->aliases->deleteWhere([
            ['column' => 'code', 'operator' => 'IN', 'value' => $codes],
            ['column' => 'type', 'operator' => '=', 'value' => $type],
        ]);
    }
}
