<?php

namespace Siren\Collaborators\Service\Providers;

use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;

class CollaboratorSubmissionJwtProvider
{
    private ?JwtPayloadBuilder $builder = null;

    /**
     * Returns a JWT payload builder instance for collaborator submissions.
     *
     * @return JwtPayloadBuilder The JWT builder instance, kept per provider instance.
     */
    public function getBuilder(): JwtPayloadBuilder
    {
        return $this->builder ??= new JwtPayloadBuilder();
    }

    /**
     * Replaces the builder with an empty one and returns it. A signup starts
     * from nothing, so a claim an earlier signup in the same request set, such
     * as the distributors it named, never reaches this one's links.
     */
    public function startOver(): JwtPayloadBuilder
    {
        return $this->builder = new JwtPayloadBuilder();
    }
}
