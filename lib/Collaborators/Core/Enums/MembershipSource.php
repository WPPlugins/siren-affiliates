<?php

namespace Siren\Collaborators\Core\Enums;

/**
 * What put a collaborator in a program, a distributor or a collaborator
 * group, or what took them out.
 *
 * Each source names its own record in a {@see \Siren\Collaborators\Core\Models\MembershipCause}
 * where it has one: the member who acted for a person, the form for a form,
 * the recipe for a recipe and the enroller for an enroller.
 */
enum MembershipSource: string
{
    /** A member of the organization, by hand or through the API. */
    case Person = 'person';

    /** An application or signup form, at signup or at approval. */
    case Form = 'form';

    /** A recipe being applied. */
    case Recipe = 'recipe';

    /** An auto-enroller. Written by the enroller slice. */
    case Enroller = 'enroller';

    /** A move of the site's records to Siren Cloud, or a merge of two records. */
    case Migration = 'migration';

    /**
     * A membership from before Siren kept its history, a write that named no
     * cause, or, as an end, a row that went by a path that keeps no history.
     */
    case Unknown = 'unknown';

    /**
     * Only ever an end: the add that opened the hold failed before it wrote
     * the row, so the hold never held a membership.
     */
    case Failed = 'failed';
}
