<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * A list of places that the collaborator create and update routes take, such
 * as the `distributors` a person is in, and what it takes to save it.
 *
 * Each kind of place that a collaborator's record lists registers one in the
 * membership list registry, from the domain that owns the kind, so a build
 * lists only the kinds it has. A list only declares itself.
 * {@see \Siren\Collaborators\Service\Services\CollaboratorMembershipLists}
 * owns everything else: which routes may save a list, what a save adds and
 * drops, and the plan check before a save adds anyone. The rows themselves
 * are written through the {@see MembershipKind} of the same id, by way of the
 * membership ledger.
 *
 * @see \Siren\Collaborators\Core\Events\MembershipListRegistryInitiated
 */
interface MembershipList
{
    /**
     * The kind of place, as {@see \Siren\Collaborators\Core\Models\MembershipPlace}
     * and {@see MembershipKind::getId()} name it.
     */
    public static function getId(): string;

    /** The request field that holds the whole list, such as "distributors". */
    public function getField(): string;

    /**
     * The capability a plan needs before a save may add someone to a place of
     * this list, or null when every plan may. Keeping and dropping places
     * needs none.
     *
     * @see \Siren\Users\Core\Enums\Capabilities
     */
    public function getRequiredCapability(): ?string;

    /**
     * Whether a person can hold a place of this list another way than their
     * own row, such as a program or distributor that a collaborator group
     * gives. The collaborator read lists those with their own, so a save
     * that sends the list back adds none of them unless it names its places
     * as its own.
     */
    public function canBeGivenOtherwise(): bool;

    /**
     * Whether a place of this list gives its members places of other lists,
     * as a collaborator group does. When a request sends such a list, the
     * places it adds to the other lists wait until the groups it leaves the
     * person in are saved.
     */
    public function givesOtherPlaces(): bool;

    /**
     * The fields a new row of this list starts with, such as a group
     * member's empty metadata, or [] when the row carries only the ids.
     *
     * @return array<string, mixed>
     */
    public function getNewRowFields(): array;
}
