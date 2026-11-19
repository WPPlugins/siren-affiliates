<?php

namespace Siren\Programs\Core\Interfaces;

/**
 * One rule a program must meet before it can run, added by the package that
 * owns what the rule reads. Programs holds the rules every edition shares
 * (CoreProgramReadinessCheck). Plus adds the cascade rule
 * (CascadeGroupReadinessCheck), since collaborator groups live there.
 *
 * Registered through ProgramReadinessCheckRegistryInitiated.
 */
interface ProgramReadinessCheck
{
    /**
     * The keys this rule finds missing, such as
     * `engagementTypes.referredSiteVisit.collaboratorGroupId`. Empty when the
     * rule holds. Each key starts with the request field it belongs to, so
     * ProgramReadinessService can sort it into the wizard's step order.
     *
     * @param array<string, mixed> $definition The stored program with the request's values laid over it, in the request's shape.
     * @return list<string>
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException When what the rule reads can't be read. Never answered as met.
     */
    public function missing(?int $programId, array $definition): array;
}
