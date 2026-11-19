<?php

namespace Siren\Users\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastore as RevokedSessionDatastoreInterface;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastoreHandler;
use Siren\Users\Core\Datastores\RevokedSession\RevokedSessionDatastore;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore as UserDatastoreInterface;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastoreHandler;
use Siren\Users\Core\Datastores\User\UserDatastore;
use Siren\Users\Core\Interfaces\EmailConfirmationWindows;
use Siren\Users\Core\Interfaces\EntitlementProvider;
use Siren\Users\Core\Interfaces\ExternalSignInProvider;
use Siren\Users\Core\Interfaces\LoginHandoffConfigProvider;
use Siren\Users\Core\Interfaces\LoginHandoffIdentityAuthority;
use Siren\Users\Core\Interfaces\SignInReturnUrlProvider;
use Siren\Users\Core\Interfaces\IdentityProvider;
use Siren\Users\Core\Interfaces\IdentityProvisioner;
use Siren\Users\Core\Interfaces\PasswordHasher as PasswordHasherInterface;
use Siren\Users\Service\Datastores\RevokedSession\RevokedSessionDatabaseDatastoreHandler;
use Siren\Users\Service\Datastores\User\UserDatabaseDatastoreHandler;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Core\Interfaces\OrganizationPlanReader;
use Siren\Users\Service\Providers\EntitlementTokenOrganizationPlanReader;
use Siren\Users\Core\Interfaces\PlanGate;
use Siren\Users\Service\Services\PlanGateService;
use Siren\Users\Core\Interfaces\CollaboratorAddressLinkSender;
use Siren\Users\Service\Senders\UnavailableCollaboratorAddressLinkSender;
use Siren\Users\Service\Providers\NullEmailConfirmationWindows;
use Siren\Users\Service\Providers\NullEntitlementProvider;
use Siren\Users\Service\Providers\SessionEntitlementTokenProvider;
use Siren\Users\Service\Providers\NullIdentityProvider;
use Siren\Users\Service\Providers\NullIdentityProvisioner;
use Siren\Users\Service\Providers\NullExternalSignInProvider;
use Siren\Users\Service\Providers\NullLoginHandoffConfigProvider;
use Siren\Users\Service\Providers\NullLoginHandoffIdentityAuthority;
use Siren\Users\Service\Providers\NullSignInReturnUrlProvider;
use Siren\Users\Service\Rest\CompleteExternalSignIn;
use Siren\Users\Service\Rest\CompleteLoginHandoff;
use Siren\Users\Service\Rest\GetWebsiteSignIn;
use Siren\Users\Service\Rest\IssueWebsiteHandoff;
use Siren\Users\Service\Rest\CollaboratorLinks;
use Siren\Users\Service\Rest\ListExternalSignInProviders;
use Siren\Users\Service\Rest\StartExternalSignIn;
use Siren\Users\Service\Rest\GetCurrentUser;
use Siren\Users\Service\Rest\ListMemberships;
use Siren\Users\Service\Rest\Login;
use Siren\Users\Service\Rest\RefreshToken;
use Siren\Users\Service\Rest\Register;
use Siren\Users\Service\Rest\RegisterOrg;
use Siren\Users\Service\Rest\SelectOrg;
use Siren\Users\Service\Rest\ConfirmEmail;
use Siren\Users\Service\Rest\ConfirmEmailFromLink;
use Siren\Users\Service\Rest\SendConfirmationLink;
use Siren\Users\Service\Rest\SendEmailConfirmationCode;
use Siren\Users\Service\Rest\Logout;
use Siren\Users\Service\Rest\SwitchOrg;
use Siren\Users\Service\Services\PasswordHasher;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            UserDatabaseDatastoreHandler::class => UserDatastoreHandler::class,
            UserDatastore::class => UserDatastoreInterface::class,
            RevokedSessionDatabaseDatastoreHandler::class => RevokedSessionDatastoreHandler::class,
            RevokedSessionDatastore::class => RevokedSessionDatastoreInterface::class,
            PasswordHasher::class => PasswordHasherInterface::class,
            NullIdentityProvider::class => IdentityProvider::class,
            NullIdentityProvisioner::class => IdentityProvisioner::class,
            NullExternalSignInProvider::class => ExternalSignInProvider::class,
            NullSignInReturnUrlProvider::class => SignInReturnUrlProvider::class,
            NullLoginHandoffConfigProvider::class => LoginHandoffConfigProvider::class,
            NullLoginHandoffIdentityAuthority::class => LoginHandoffIdentityAuthority::class,
            NullEntitlementProvider::class => EntitlementProvider::class,
            NullEmailConfirmationWindows::class => EmailConfirmationWindows::class,
            SessionEntitlementTokenProvider::class => EntitlementTokenProvider::class,
            // The org's plan, for wherever a platform binds none of its own.
            EntitlementTokenOrganizationPlanReader::class => OrganizationPlanReader::class,
            PlanGateService::class => PlanGate::class,
            UnavailableCollaboratorAddressLinkSender::class => CollaboratorAddressLinkSender::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            Login::class,
            Register::class,
            RegisterOrg::class,
            \Siren\Users\Service\Rest\GetSignupOptions::class,
            RefreshToken::class,
            GetCurrentUser::class,
            SelectOrg::class,
            // A typed-in address is confirmed with Zitadel's emailed code
            // before its first session.
            ConfirmEmail::class,
            SendEmailConfirmationCode::class,
            ConfirmEmailFromLink::class,
            SendConfirmationLink::class,
            // A founder signed in before confirming confirms from the app's
            // banner, and can fix a mistyped address first.
            Rest\IssueSessionConfirmationToken::class,
            Rest\ChangeUnconfirmedEmail::class,
            ListMemberships::class,
            SwitchOrg::class,
            Logout::class,
            ListExternalSignInProviders::class,
            StartExternalSignIn::class,
            CompleteExternalSignIn::class,
            // Sign-in shared with the Siren website: the website hands a
            // signed-in person to the app, the app hands one back, and the
            // sign-in screen asks whether either runs here.
            CompleteLoginHandoff::class,
            IssueWebsiteHandoff::class,
            GetWebsiteSignIn::class,
            // A signed-in person links collaborators to their account through
            // an invite or a single-use link to another address, and unlinks them.
            CollaboratorLinks\DescribeCollaboratorInvite::class,
            CollaboratorLinks\ClaimCollaboratorInvite::class,
            CollaboratorLinks\RequestCollaboratorEmailLink::class,
            CollaboratorLinks\ConfirmCollaboratorEmailLink::class,
            CollaboratorLinks\UnlinkCollaborator::class,
        ];
    }
}
