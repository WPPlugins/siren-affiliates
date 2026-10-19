<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Core\Support\ExactEmailAddress;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Enums\IdentityOutcome;
use Siren\Users\Core\Interfaces\ExternalSignInProvider;
use Siren\Users\Core\Interfaces\SignInReturnUrlProvider;
use Siren\Users\Core\Models\ExternalIdentity;
use Siren\Users\Core\Models\ExternalSignInOption;
use Siren\Users\Service\Exceptions\ExpiredExternalSignInException;
use Siren\Users\Service\Exceptions\ExternalSignInRejectedException;
use Siren\Users\Service\Exceptions\ExternalIdentityMismatchException;
use Siren\Users\Service\Exceptions\InvalidCredentialsException;
use Siren\Users\Service\Exceptions\ProvisioningException;
use Siren\Users\Service\Exceptions\SignInRefusedException;

/**
 * Signs people in to Siren through another account, such as Google, GitHub
 * or Microsoft, and lets an invited person join with one.
 *
 * The identity authority confirms who the person is. Everything after that
 * is the ordinary sign-in: the same account lookup, plan check, org choice
 * and tokens as a password sign-in, through {@see AuthService}.
 *
 * A person the authority confirms but Siren has no account for gets a short
 * lived identity token instead of a session. The invite screens trade that
 * token for an account in the org that invited them, through
 * {@see register()}. Without an invite there is nothing to join, so the
 * token goes unused.
 *
 * @see \Siren\Users\Core\Interfaces\ExternalSignInProvider
 * @see \Siren\Users\Service\Rest\CompleteExternalSignIn
 */
class ExternalSignInService
{
    /**
     * How long an invited person has to finish joining after signing in with
     * another account.
     */
    protected const IDENTITY_TOKEN_TTL = 600;

    protected const IDENTITY_TOKEN_TYPE = 'external-identity';

    public function __construct(
        protected ExternalSignInProvider $provider,
        protected SignInReturnUrlProvider $returnUrl,
        protected AuthService $authService,
        protected UserDatastore $users,
        protected JwtStrategy $jwtStrategy,
        protected SecretProvider $secretProvider
    ) {
    }

    /**
     * The providers the sign-in screen offers. Empty when the deployment
     * cannot finish a sign-in, so no button leads nowhere.
     *
     * @return array<int, array{slug: string, label: string}>
     */
    public function providers(): array
    {
        if ($this->returnUrl->getExternalSignInReturnUrl() === '') {
            return [];
        }

        return array_map(
            fn(ExternalSignInOption $option) => ['slug' => $option->getSlug(), 'label' => $option->getLabel()],
            $this->provider->listProviders()
        );
    }

    /**
     * Starts a sign-in with the named provider.
     *
     * @param string $slug A slug from {@see providers()}.
     * @return string The address to send the browser to.
     * @throws SignInRefusedException When the provider is unknown or the sign-in could not start.
     */
    public function start(string $slug): string
    {
        $returnUrl = $this->returnUrl->getExternalSignInReturnUrl();

        $option = null;
        foreach ($returnUrl === '' ? [] : $this->provider->listProviders() as $candidate) {
            if ($candidate->getSlug() === $slug) {
                $option = $candidate;
                break;
            }
        }

        if ($option === null) {
            throw new SignInRefusedException('That sign-in option is not available.', SignInRefusedException::REASON_PROVIDER_UNAVAILABLE);
        }

        $failureUrl = $returnUrl . (str_contains($returnUrl, '?') ? '&' : '?') . 'failed=1';
        $authUrl = $this->provider->startSignIn($option->getId(), $returnUrl, $failureUrl);

        if ($authUrl === null) {
            throw new SignInRefusedException('Sign-in is unavailable right now. Please try again shortly.', SignInRefusedException::REASON_PROVIDER_UNAVAILABLE);
        }

        return $authUrl;
    }

    /**
     * Asks the identity authority who the person is, from the values the
     * provider returned to the app.
     *
     * @param string $intentId
     * @param string $intentToken
     * @return ExternalIdentity The confirmed identity. Its email is the address Siren knows the person by.
     * @throws ExternalSignInRejectedException When the sign-in proved nothing. Carries the reason.
     * @throws SignInRefusedException When the identity authority could not be asked.
     */
    public function confirmIdentity(string $intentId, string $intentToken): ExternalIdentity
    {
        $result = $this->provider->completeSignIn($intentId, $intentToken);

        if ($result->getOutcome() === IdentityOutcome::Unavailable) {
            throw new SignInRefusedException('Authentication service is unavailable. Please try again shortly.', SignInRefusedException::REASON_PROVIDER_UNAVAILABLE);
        }

        $identity = $result->getIdentity();

        if ($identity === null || (!$result->isVerified() && !$result->hasNoAccount())) {
            throw new ExternalSignInRejectedException(\esc_html($result->getReason() ?? 'rejected'));
        }

        return $identity;
    }

    /**
     * Signs in a confirmed person.
     *
     * Returns the same payload as a password sign-in when Siren has an
     * account for the person, with their address under `email`. Returns
     * `needsAccount`, `email` and `identityToken` when it has none.
     *
     * @param ExternalIdentity $identity From {@see confirmIdentity()}.
     * @param int|null $orgId The org to sign in to, when the person came from an org's own sign-in link.
     * @return array<string, mixed>
     * @throws SignInRefusedException When the account or its membership cannot sign in.
     * @throws \Siren\Users\Service\Exceptions\EntitlementException When the plan check refuses.
     * @throws InvalidCredentialsException
     * @throws DatastoreErrorException
     */
    public function signIn(ExternalIdentity $identity, ?int $orgId = null): array
    {
        $email = $identity->getEmail();

        // An identity with no account in the authority, or one the authority
        // knows but Siren does not, has nothing to sign in to yet.
        if ($identity->getAuthorityUserId() === null || !$this->hasLocalAccount($email)) {
            return [
                'needsAccount' => true,
                'email' => $email,
                'identityToken' => $this->issueIdentityToken($identity),
            ];
        }

        $session = $orgId
            ? $this->authService->loginVerifiedIdentity($email, $orgId)
            : $this->authService->authenticateVerifiedIdentity($email);

        return array_merge($session, ['email' => $email]);
    }

    /**
     * Creates the account for an invited person who signed in with another
     * account, and adds them to the inviting org with the invited role.
     *
     * @param string $identityToken From {@see complete()}.
     * @param string $invitedEmail The address the invitation was sent to.
     * @param int $orgId The inviting org. The tenant context must already point at it.
     * @param string $role The invited role.
     * @return array<string, mixed>
     * @throws ExpiredExternalSignInException When the identity token is not valid.
     * @throws ExternalIdentityMismatchException When the person signed in as someone other than the invited address.
     * @throws ProvisioningException When the identity authority could not create the account.
     * @throws DuplicateEntryException When the account is already in the org, or another account's address only looks like this one.
     * @throws DatastoreErrorException
     */
    public function register(string $identityToken, string $invitedEmail, int $orgId, string $role): array
    {
        $identity = $this->readIdentityToken($identityToken);

        // Exactly the invited address, apart from the letter case of A to Z.
        // A look-alike, such as the address with a trailing space or an
        // accented letter, is someone else.
        if (!ExactEmailAddress::same($identity->getEmail(), trim($invitedEmail))) {
            throw new ExternalIdentityMismatchException(\esc_html($invitedEmail));
        }

        // An address the database treats as another account's, such as one
        // with an accented letter, can't become an account here. Refused
        // before the identity authority creates anything.
        $email = trim($invitedEmail);
        if ($this->users->addressIsTaken($email) && !$this->hasLocalAccount($email)) {
            throw new DuplicateEntryException('Another account already uses an address the database treats as this one.');
        }

        // Asserted first, as register() does, so a local account is never
        // created that the identity authority cannot sign in.
        $provision = $this->provider->createAccount($identity);
        if (!$provision->canProceed()) {
            throw new ProvisioningException();
        }

        return $this->authService->registerVerifiedIdentity($email, $orgId, $role);
    }

    /**
     * Whether an account has exactly this address. A look-alike address,
     * such as one with an accented or full-width letter, a trailing space or
     * the Kelvin sign, has none, so it never signs in to someone else's.
     *
     * @throws DatastoreErrorException
     */
    protected function hasLocalAccount(string $email): bool
    {
        try {
            $this->users->getByEmail($email);

            return true;
        } catch (RecordNotFoundException $e) {
            return false;
        }
    }

    protected function issueIdentityToken(ExternalIdentity $identity): string
    {
        $now = time();

        return $this->jwtStrategy->encode([
            'type' => self::IDENTITY_TOKEN_TYPE,
            'jti' => bin2hex(random_bytes(16)),
            'identity' => $identity->toArray(),
            'iat' => $now,
            'exp' => $now + self::IDENTITY_TOKEN_TTL,
        ], $this->secretProvider->getSecret());
    }

    /**
     * @throws ExpiredExternalSignInException
     */
    protected function readIdentityToken(string $token): ExternalIdentity
    {
        try {
            $payload = $this->jwtStrategy->decode($token, $this->secretProvider->getSecret());
        } catch (JwtException $e) {
            throw new ExpiredExternalSignInException();
        }

        if (($payload['type'] ?? '') !== self::IDENTITY_TOKEN_TYPE || (isset($payload['exp']) && $payload['exp'] < time())) {
            throw new ExpiredExternalSignInException();
        }

        $identity = is_array($payload['identity'] ?? null) ? ExternalIdentity::fromArray($payload['identity']) : null;

        if ($identity === null) {
            throw new ExpiredExternalSignInException();
        }

        return $identity;
    }
}
