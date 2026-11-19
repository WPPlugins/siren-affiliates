<?php

namespace Siren\Recipes\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * One kind of record a recipe variable can stand for, such as `program`.
 *
 * A recipe's `variables` stanza names a type by this id. The domain that
 * keeps that kind of record registers its type on
 * {@see \Siren\Recipes\Core\Events\RecipeVariableTypeRegistryInitiated}, so a
 * build that strips the domain, such as Lite without program groups, holds
 * no such type and the recipe validator refuses a variable of it.
 *
 * Which recipe stanza a type stands in for is fixed in
 * {@see \Siren\Recipes\Core\Models\RecipeVariables::STANDS_FOR}, so the
 * validator can read it on every edition. Adding a type takes three things:
 * this class registered by its domain, its entry in STANDS_FOR, and a place
 * in {@see \Siren\Recipes\Core\Models\RecipeVariables::references()}
 * that may name it, with the check that owns that place reading
 * {@see \Siren\Recipes\Core\Models\RecipeVariables::keysFor()}.
 *
 * @see docs/architecture/recipe-variables.md
 */
interface RecipeVariableType
{
    /** The type a recipe writes, such as `program` or `programGroup`. */
    public static function getId(): string;

    /** What a merchant calls one record of this kind, in lower case, such as "program group". */
    public function getNoun(): string;

    /**
     * The ids that name a record of this kind the current caller may use, in
     * the order given. The lookup goes through the domain's own datastore
     * read path, so on Siren Cloud an id from another organization is
     * missing exactly like an id that does not exist
     * ({@see \Siren\Core\Service\Services\ExistingRecords}). A record in
     * the trash counts as missing, the same as one deleted for good.
     *
     * @param list<int> $ids Positive whole numbers.
     * @return list<int>
     * @throws DatastoreErrorException When the lookup itself fails. Never answered with an empty list.
     */
    public function existingIds(array $ids): array;

    /**
     * The name of each record the ids name, by id. An id with no record in
     * the caller's scope is left out.
     *
     * @param list<int> $ids
     * @return array<int, string>
     * @throws DatastoreErrorException When the lookup itself fails.
     */
    public function namesOf(array $ids): array;
}
