<?php

namespace Siren\Organizations\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Organizations\Core\Events\OrgRenamed;
use Siren\Organizations\Core\Events\OrgSlugChanged;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore as OrgDatastoreInterface;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastoreHandler;
use Siren\Organizations\Core\Datastores\Org\OrgDatastore;
use Siren\Organizations\Service\Datastores\Org\OrgDatabaseDatastoreHandler;
use Siren\Organizations\Service\Listeners\CreateNoteForOrgRenamed;
use Siren\Organizations\Service\Listeners\CreateNoteForOrgSlugChanged;
use Siren\Organizations\Service\Listeners\RegisterOrgNoteSourceDataResolver;
use Siren\Organizations\Service\Rest\GetOrgById;
use Siren\Organizations\Service\Rest\GetOrgs;
use Siren\Organizations\Service\Rest\ChangeOrgSlug;
use Siren\Organizations\Service\Rest\ChangeOrgTimeZone;
use Siren\Organizations\Service\Rest\CheckOrgSlug;
use Siren\Organizations\Service\Rest\LookupOrg;
use Siren\Organizations\Service\Rest\UpdateOrg;

final class Initializer implements HasClassDefinitions, HasControllers, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            OrgDatabaseDatastoreHandler::class => OrgDatastoreHandler::class,
            OrgDatastore::class => OrgDatastoreInterface::class,
        ];
    }

    public function getControllers(): array
    {
        // There is no "create org" route, on purpose. An org comes to exist
        // with its first admin, through signup (POST /auth/register-org) or
        // provisioning (POST /provisioning/orgs, behind the provisioning
        // secret). A bare POST /orgs let any org admin claim any free slug
        // and left an org with no member to own it.
        return [
            GetOrgs::class,
            UpdateOrg::class,
            ChangeOrgSlug::class,
            ChangeOrgTimeZone::class,
            LookupOrg::class,    // Must come before GetOrgById: /orgs/lookup vs /orgs/{id}
            CheckOrgSlug::class, // Likewise: /orgs/slug-check vs /orgs/{id}
            GetOrgById::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle>>
     */
    public function getListeners(): array
    {
        return [
            // Orgs are a SaaS-only concept; the 'org' sourceType resolver is
            // registered here so WordPress builds (which don't load this
            // initializer) never try to autowire OrgDatastore.
            NoteSourceDataResolverRegistryInitiated::class => RegisterOrgNoteSourceDataResolver::class,
            // An admin renamed the org. The note keeps both names and who did it.
            OrgRenamed::class => CreateNoteForOrgRenamed::class,
            // An admin changed the org's slug. The note keeps both slugs and who did it.
            OrgSlugChanged::class => CreateNoteForOrgSlugChanged::class,
        ];
    }
}
