<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * One sale rule a program or a distributor carries: a choice about whom a
 * sale may credit, decided per collaborator once the sale's buyer is known
 * (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * Each rule is stored per record as one config row keyed by its id, and a
 * record with no row reads as the rule's default. Its id is also the
 * boolean field of the program and distributor routes and the rule's key
 * in a recipe.
 *
 * Rules register through {@see \Siren\Programs\Core\Events\SaleRuleRegistryInitiated}.
 */
interface SaleRule
{
    /**
     * The rule's id: its config key, its API field and its recipe key.
     */
    public function getId(): string;

    /**
     * The rule's name in the builder.
     */
    public function getLabel(): string;

    /**
     * The sentence under the rule's name in the builder.
     */
    public function getDescription(): string;

    /**
     * Whether a record with no saved value has the rule on.
     */
    public function isOnByDefault(): bool;

    /**
     * Whether the sale credits nothing to this collaborator here, given who
     * bought it. A rule reads nothing itself: it asks the buyer.
     *
     * @throws DatastoreErrorException When the buyer could not be read.
     */
    public function leavesOut(SaleBuyer $buyer, int $collaboratorId): bool;
}
