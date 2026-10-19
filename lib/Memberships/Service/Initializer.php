<?php

namespace Siren\Memberships\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore as MembershipDatastoreInterface;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastoreHandler;
use Siren\Memberships\Core\Datastores\Membership\MembershipDatastore;
use Siren\Memberships\Core\Datastores\MembershipProperty\Interfaces\MembershipPropertyDatastore as MembershipPropertyDatastoreInterface;
use Siren\Memberships\Core\Datastores\MembershipProperty\Interfaces\MembershipPropertyDatastoreHandler;
use Siren\Memberships\Core\Datastores\MembershipProperty\MembershipPropertyDatastore;
use Siren\Memberships\Core\Datastores\OrgInvite\Interfaces\OrgInviteDatastore as OrgInviteDatastoreInterface;
use Siren\Memberships\Core\Datastores\OrgInvite\Interfaces\OrgInviteDatastoreHandler;
use Siren\Memberships\Core\Datastores\OrgInvite\OrgInviteDatastore;
use Siren\Memberships\Service\Datastores\Membership\MembershipDatabaseDatastoreHandler;
use Siren\Memberships\Service\Datastores\MembershipProperty\MembershipPropertyDatabaseDatastoreHandler;
use Siren\Memberships\Service\Datastores\OrgInvite\OrgInviteDatabaseDatastoreHandler;
use Siren\Memberships\Core\Interfaces\MemberInviteMailer;
use Siren\Memberships\Service\Rest\AcceptInvite;
use Siren\Memberships\Service\Senders\UnavailableMemberInviteMailer;
use Siren\Memberships\Service\Rest\AddMember;
use Siren\Memberships\Service\Rest\GetMemberProperties;
use Siren\Memberships\Service\Rest\ListInvites;
use Siren\Memberships\Service\Rest\ListMembers;
use Siren\Memberships\Service\Rest\RemoveMember;
use Siren\Memberships\Service\Rest\ResendInvite;
use Siren\Memberships\Service\Rest\RevokeInvite;
use Siren\Memberships\Service\Rest\SetMemberProperties;
use Siren\Memberships\Service\Rest\UpdateMemberRole;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            MembershipDatabaseDatastoreHandler::class => MembershipDatastoreHandler::class,
            MembershipDatastore::class => MembershipDatastoreInterface::class,
            MembershipPropertyDatabaseDatastoreHandler::class => MembershipPropertyDatastoreHandler::class,
            MembershipPropertyDatastore::class => MembershipPropertyDatastoreInterface::class,
            OrgInviteDatabaseDatastoreHandler::class => OrgInviteDatastoreHandler::class,
            OrgInviteDatastore::class => OrgInviteDatastoreInterface::class,
            // The default for a platform with no invite mailer of its own.
            // It sends nothing and says so. The SaaS binds its mailer over it.
            UnavailableMemberInviteMailer::class => MemberInviteMailer::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            ListMembers::class,
            AddMember::class,
            UpdateMemberRole::class,
            RemoveMember::class,
            AcceptInvite::class,
            ListInvites::class,
            ResendInvite::class,
            RevokeInvite::class,
            GetMemberProperties::class,
            SetMemberProperties::class,
        ];
    }
}
