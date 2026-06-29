<?php

namespace Siren\Collaborators\Service\Providers;

use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;

class CollaboratorSubmissionJwtProvider
{
    use WithInstanceCache;

    /**
     * Returns a JWT payload builder instance for collaborator submissions.
     *
     * @return JwtPayloadBuilder The JWT builder instance, cached per class instance.
     */
    public function getBuilder(): JwtPayloadBuilder
    {
        return $this->getFromInstanceCache('provider', fn() => new JwtPayloadBuilder());
    }
}