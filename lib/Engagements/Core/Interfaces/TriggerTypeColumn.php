<?php

namespace Siren\Engagements\Core\Interfaces;

/**
 * The column on the engagements table that records an engagement's type.
 *
 * The type is a record about the engagement, and the engagement is what a
 * collaborator earns on. A table made by an older version may not have the
 * column, and a database user may not be allowed to add it. Neither stops an
 * engagement opening, or an update finishing.
 */
interface TriggerTypeColumn
{
    /**
     * Whether a new engagement can record its type. The answer is kept for the
     * rest of the request.
     */
    public function isPresent(): bool;

    /**
     * Adds the column when it's missing. A refusal is logged, and never thrown.
     */
    public function add(): void;
}
