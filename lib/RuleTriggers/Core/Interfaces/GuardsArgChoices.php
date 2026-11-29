<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * A choice source whose choices show records that need their own
 * permission, such as the org's application forms and their questions.
 *
 * `GET /rule-triggers/{id}/args/{key}/choices` asks for read on programs,
 * which every staff role has. That is too weak a guard for choices drawn
 * from records a role may not read. A source that implements this names the
 * record class a member must also be allowed to read, and the route checks
 * it beside its own guard, so the choices route is never a second door to
 * those records.
 */
interface GuardsArgChoices
{
    /**
     * The record class a member must be allowed to read to see the
     * setting's choices, or null when the route's own guard is enough.
     *
     * @return class-string|null
     */
    public function choicesNeedReadOf(string $argKey): ?string;
}
