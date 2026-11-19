<?php

namespace Siren\Programs\Core\Interfaces;

/**
 * Whether the caller of the current request may read program names, on the
 * shared record routes a collaborator's session also reaches (A164, A175).
 *
 * Asked by every shared field resolver that names a program: an obligation's
 * `programName` and `programId`, an engagement's `programName`, and a
 * collaborator's `programs`. A resolver whose caller may not read names is
 * not registered for that request, so a request naming the field gets rows
 * without it, as it does for any unknown field (FieldResolverMiddleware
 * ignores unknown fields). Siren Cloud's report route also asks it, and
 * its collaborator report policy then refuses a program filter or
 * breakdown.
 *
 * WordPress binds {@see \Siren\Programs\Core\Services\EveryoneReadsProgramNames},
 * so its portal keeps program names. Siren Cloud binds
 * {@see \Siren\SaaS\Programs\OrgWideReadsProgramNames}, so only a session
 * with org-wide access reads them. Routes that only a collaborator's session
 * reaches (the person routes, the portal routes, the record activity
 * projection) never send a name and don't ask.
 */
interface ProgramNameAudience
{
    public function readsProgramNames(): bool;
}
