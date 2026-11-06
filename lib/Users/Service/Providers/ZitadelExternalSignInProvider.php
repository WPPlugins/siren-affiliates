<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Core\Support\ExactEmailAddress;
use Siren\Users\Core\Enums\IdentityOutcome;
use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\ExternalSignInProvider;
use Siren\Users\Core\Interfaces\ZitadelConfigProvider;
use Siren\Users\Core\Models\ExternalIdentity;
use Siren\Users\Core\Models\ExternalSignInOption;
use Siren\Users\Core\Models\ExternalSignInResult;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * Signs people in through Google, GitHub or Microsoft using Zitadel's
 * identity provider intents, the same way the Siren and Novatorius websites
 * do against the same Zitadel instance.
 *
 * Nothing in Zitadel needs to change for this. The providers are the ones the
 * instance already offers, and the calls use the login service account the
 * password check already uses. No OIDC application is involved: Siren issues
 * its own tokens once Zitadel has confirmed the account, as it does after a
 * password check.
 *
 * The flow:
 * 1. POST /v2/idp_intents starts a sign-in and returns the provider's address.
 * 2. The provider returns the browser to the app with an intent id and token.
 * 3. POST /v2/idp_intents/{id} reads the result back with that token.
 * 4. When the provider account is not linked to a Zitadel account yet, the
 *    Zitadel account with the same confirmed email address is found and
 *    linked. No address, or an address the provider never confirmed, is
 *    refused, because linking on an unconfirmed address would hand over
 *    someone else's account.
 * 5. POST /v2/sessions with the intent as its check is the proof. Zitadel
 *    creates the session only for a successful intent that belongs to that
 *    account, just as it creates one only for a correct password.
 *
 * @see \Siren\Users\Core\Interfaces\ExternalSignInProvider
 * @see \Siren\Users\Service\Providers\ZitadelIdentityProvider
 */
class ZitadelExternalSignInProvider implements ExternalSignInProvider
{
    /**
     * Providers that confirm an email address before they assert it. Google
     * also sends an explicit flag. GitHub does not, so it is trusted by type,
     * because a GitHub profile can only show an address the owner verified.
     * Microsoft is left out on purpose: a directory admin can put any address
     * on an account without verifying it, so trusting it would let anyone with
     * their own directory link to, and sign in as, any Siren account. Any
     * provider not listed needs the explicit flag.
     */
    protected const PROVIDERS_THAT_CONFIRM_EMAIL = ['google', 'github'];

    /**
     * Zitadel provider types mapped to the slug and label the sign-in screen shows.
     */
    protected const KNOWN_TYPES = [
        'IDENTITY_PROVIDER_TYPE_GOOGLE' => ['google', 'Google'],
        'IDENTITY_PROVIDER_TYPE_GITHUB' => ['github', 'GitHub'],
        'IDENTITY_PROVIDER_TYPE_GITHUB_ES' => ['github', 'GitHub'],
        'IDENTITY_PROVIDER_TYPE_AZURE_AD' => ['microsoft', 'Microsoft'],
    ];

    /** @var ExternalSignInOption[]|null */
    protected ?array $providers = null;

    public function __construct(
        protected FetchStrategy $fetchStrategy,
        protected ZitadelConfigProvider $config
    ) {
    }

    /**
     * Reads the providers the instance's login settings offer.
     *
     * @inheritDoc
     */
    public function listProviders(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }

        $response = $this->call('GET', '/v2/settings/login/idps?ctx.instance=true', null, $this->config->getLoginPat());
        if ($response === null || !$this->isSuccess($response)) {
            // Not cached, so the next request asks again.
            return [];
        }

        $options = [];
        foreach ($this->listOf($this->json($response)['identityProviders'] ?? null) as $idp) {
            $id = is_string($idp['id'] ?? null) ? $idp['id'] : '';
            $name = is_string($idp['name'] ?? null) ? trim($idp['name']) : '';
            $type = is_string($idp['type'] ?? null) ? $idp['type'] : '';

            if ($id === '') {
                continue;
            }

            [$slug, $label] = self::KNOWN_TYPES[$type] ?? [$this->slugFor($name), $name];
            if ($slug === '' || $label === '') {
                continue;
            }

            $options[$slug] = $options[$slug] ?? new ExternalSignInOption($id, $slug, $label);
        }

        return $this->providers = array_values($options);
    }

    /**
     * @inheritDoc
     */
    public function startSignIn(string $providerId, string $successUrl, string $failureUrl): ?string
    {
        $response = $this->call('POST', '/v2/idp_intents', [
            'idpId' => $providerId,
            'urls' => ['successUrl' => $successUrl, 'failureUrl' => $failureUrl],
        ], $this->config->getLoginPat());

        if ($response === null || !$this->isSuccess($response)) {
            return null;
        }

        $authUrl = $this->json($response)['authUrl'] ?? null;

        return is_string($authUrl) && str_starts_with($authUrl, 'https://') ? $authUrl : null;
    }

    /**
     * @inheritDoc
     */
    public function completeSignIn(string $intentId, string $intentToken): ExternalSignInResult
    {
        $pat = $this->config->getLoginPat();

        if ($this->issuer() === '' || $pat === '') {
            return new ExternalSignInResult(IdentityOutcome::Unavailable, null, 'not-configured');
        }

        if ($intentId === '' || $intentToken === '') {
            return new ExternalSignInResult(IdentityOutcome::Rejected, null, 'missing-intent');
        }

        $response = $this->call('POST', '/v2/idp_intents/' . rawurlencode($intentId), ['idpIntentToken' => $intentToken], $pat);
        if ($failure = $this->failureFor($response, 'intent')) {
            return $failure;
        }

        $data = $this->json($response);
        $information = is_array($data['idpInformation'] ?? null) ? $data['idpInformation'] : [];
        $claims = $this->unwrapClaims(is_array($information['rawInformation'] ?? null) ? $information['rawInformation'] : []);
        [$email, $emailConfirmed] = $this->emailFrom($claims);

        $providerId = is_string($information['idpId'] ?? null) ? $information['idpId'] : '';
        $providerUserId = is_string($information['userId'] ?? null) ? $information['userId'] : '';
        $providerUserName = is_string($information['userName'] ?? null) ? $information['userName'] : '';
        $userId = is_string($data['userId'] ?? null) && $data['userId'] !== '' ? $data['userId'] : null;

        // Siren matches addresses exactly, apart from the letter case of A to
        // Z. A provider address with any other byte, such as an accented
        // letter or the Kelvin sign, can never be a Siren account's. Refused
        // even when Zitadel already links the provider account, since a link
        // made by an older, case-folding search could point at the account
        // whose address it only looks like.
        if ($email !== '' && ExactEmailAddress::comparable($email) === '') {
            return new ExternalSignInResult(IdentityOutcome::Rejected, null, ExternalSignInResult::REASON_UNUSABLE_EMAIL);
        }

        if ($userId === null) {
            if ($email === '' || $providerId === '' || $providerUserId === '') {
                return new ExternalSignInResult(IdentityOutcome::Rejected, null, 'no-email');
            }

            if (!$emailConfirmed && !$this->providerConfirmsEmail($providerId)) {
                return new ExternalSignInResult(IdentityOutcome::Rejected, null, 'unverified-email');
            }

            $identity = new ExternalIdentity(
                $email,
                $providerId,
                $providerUserId,
                $providerUserName !== '' ? $providerUserName : $email,
                null,
                $this->claim($claims, 'given_name', 'GivenName', 'first_name'),
                $this->claim($claims, 'family_name', 'FamilyName', 'last_name')
            );

            $candidates = $this->findUserIds($email, $pat);
            if ($candidates === false) {
                return new ExternalSignInResult(IdentityOutcome::Unavailable, null, 'user-search');
            }

            if ($candidates === []) {
                return new ExternalSignInResult(IdentityOutcome::NoAccount, $identity, 'no-account');
            }

            // Zitadel's search ignores case by Unicode rules, which can pair
            // two different addresses, such as one spelled with the Kelvin
            // sign and one with k. The provider account is linked only to an
            // account whose own address is exactly the one the provider
            // confirmed, whichever result that is.
            foreach ($candidates as $candidate) {
                $found = $this->call('GET', '/v2/users/' . rawurlencode($candidate), null, $pat);
                if ($failure = $this->failureFor($found, 'user')) {
                    return $failure;
                }

                $foundUser = $this->json($found)['user'] ?? [];
                $foundEmail = is_array($foundUser) ? ($foundUser['human']['email']['email'] ?? null) : null;
                if (is_string($foundEmail) && ExactEmailAddress::same(trim($foundEmail), $email)) {
                    // Someone who only typed this address in, such as at
                    // signup, may have set the account's password. Linking
                    // the provider account to it would let the address's
                    // real owner and that person share one account. The
                    // owner signs in with the password, or resets it, and
                    // confirms the address first.
                    if (($foundUser['human']['email']['isVerified'] ?? false) !== true) {
                        return new ExternalSignInResult(IdentityOutcome::Rejected, null, ExternalSignInResult::REASON_UNCONFIRMED_ACCOUNT);
                    }

                    $userId = $candidate;
                    break;
                }
            }

            if ($userId === null) {
                return new ExternalSignInResult(IdentityOutcome::Rejected, null, ExternalSignInResult::REASON_ADDRESS_MISMATCH);
            }

            // Link so the next sign-in with this provider resolves straight
            // to the account. A link that already exists is fine, and any
            // other failure shows up in the session check below.
            $this->call('POST', '/v2/users/' . rawurlencode($userId) . '/links', [
                'idpLink' => [
                    'idpId' => $providerId,
                    'userId' => $providerUserId,
                    'userName' => $identity->getProviderUserName(),
                ],
            ], $pat);
        }

        $session = $this->call('POST', '/v2/sessions', [
            'checks' => [
                'user' => ['userId' => $userId],
                'idpIntent' => ['idpIntentId' => $intentId, 'idpIntentToken' => $intentToken],
            ],
        ], $pat);
        if ($failure = $this->failureFor($session, 'session')) {
            return $failure;
        }

        // The account's own address is the one Siren knows the person by,
        // whatever address the provider account carries.
        $user = $this->call('GET', '/v2/users/' . rawurlencode($userId), null, $pat);
        if ($failure = $this->failureFor($user, 'user')) {
            return $failure;
        }

        $account = $this->json($user)['user'] ?? [];
        $accountEmail = is_array($account) ? ($account['human']['email']['email'] ?? null) : null;
        if (!is_string($accountEmail) || trim($accountEmail) === '') {
            return new ExternalSignInResult(IdentityOutcome::Rejected, null, 'account-without-email');
        }

        // A link made before unconfirmed accounts were refused above still
        // resolves here. The account's own address must be proven too.
        if (($account['human']['email']['isVerified'] ?? false) !== true) {
            return new ExternalSignInResult(IdentityOutcome::Rejected, null, ExternalSignInResult::REASON_UNCONFIRMED_ACCOUNT);
        }

        return new ExternalSignInResult(IdentityOutcome::Verified, new ExternalIdentity(
            trim($accountEmail),
            $providerId,
            $providerUserId,
            $providerUserName,
            $userId
        ));
    }

    /**
     * Creates the account with a confirmed email address, linked to the
     * provider and without a password. Uses the management token, as
     * {@see ZitadelUserProvisioner} does.
     *
     * @inheritDoc
     */
    public function createAccount(ExternalIdentity $identity): IdentityProvisionResult
    {
        $pat = $this->config->getManagementPat();

        if ($this->issuer() === '' || $pat === '') {
            return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'not-configured');
        }

        $email = $identity->getEmail();
        $localPart = strstr($email, '@', true);
        $fallbackName = $localPart !== false && $localPart !== '' ? $localPart : $email;

        // Zitadel requires both names, so a missing one holds the email's
        // local part as a placeholder. The display name uses only the names
        // the provider shared, or the address when it shared none, so a
        // placeholder never shows up in a greeting.
        $realName = trim($identity->getGivenName() . ' ' . $identity->getFamilyName());

        $response = $this->call('POST', '/v2/users/human', [
            'username' => $email,
            'profile' => [
                'givenName' => $identity->getGivenName() !== '' ? $identity->getGivenName() : $fallbackName,
                'familyName' => $identity->getFamilyName() !== '' ? $identity->getFamilyName() : $fallbackName,
                'displayName' => $realName !== '' ? $realName : $email,
            ],
            'email' => ['email' => $email, 'isVerified' => true],
            'idpLinks' => [[
                'idpId' => $identity->getProviderId(),
                'userId' => $identity->getProviderUserId(),
                'userName' => $identity->getProviderUserName() !== '' ? $identity->getProviderUserName() : $email,
            ]],
        ], $pat);

        if ($response === null) {
            return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            $userId = $this->json($response)['userId'] ?? null;

            return new IdentityProvisionResult(ProvisionOutcome::Created, is_string($userId) ? $userId : null);
        }

        if ($status === 409) {
            return new IdentityProvisionResult(ProvisionOutcome::AlreadyExists);
        }

        return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'zitadel-http-' . $status);
    }

    /**
     * Finds the Zitadel accounts whose login name Zitadel calls equal to this
     * email address, ignoring case by its own rules. The caller picks the one
     * whose address is exactly this one.
     *
     * @return string[]|false The account ids, in Zitadel's order, or false when Zitadel could not be asked.
     */
    protected function findUserIds(string $email, string $pat): array|false
    {
        $response = $this->call('POST', '/v2/users', [
            'queries' => [[
                'loginNameQuery' => ['loginName' => $email, 'method' => 'TEXT_QUERY_METHOD_EQUALS_IGNORE_CASE'],
            ]],
        ], $pat);

        if ($response === null || !$this->isSuccess($response)) {
            return false;
        }

        $ids = [];
        foreach ($this->listOf($this->json($response)['result'] ?? null) as $row) {
            $userId = $row['userId'] ?? null;

            if (is_string($userId) && $userId !== '' && !in_array($userId, $ids, true)) {
                $ids[] = $userId;
            }
        }

        return $ids;
    }

    /**
     * Maps a failed call to a result, or returns null when the call succeeded.
     * Our own token problems and Zitadel errors are Unavailable. Any other
     * refusal, such as a used or unknown intent, is Rejected.
     */
    protected function failureFor(?Response $response, string $stage): ?ExternalSignInResult
    {
        if ($response === null) {
            return new ExternalSignInResult(IdentityOutcome::Unavailable, null, $stage . '-network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return null;
        }

        if ($status === 401 || $status === 403 || $status >= 500) {
            return new ExternalSignInResult(IdentityOutcome::Unavailable, null, $stage . '-http-' . $status);
        }

        return new ExternalSignInResult(IdentityOutcome::Rejected, null, $stage . '-http-' . $status);
    }

    protected function providerConfirmsEmail(string $providerId): bool
    {
        foreach ($this->listProviders() as $option) {
            if ($option->getId() === $providerId) {
                return in_array($option->getSlug(), self::PROVIDERS_THAT_CONFIRM_EMAIL, true);
            }
        }

        return false;
    }

    /**
     * Providers nest their profile differently. Google and GitHub wrap it one
     * level down, generic OIDC returns it flat. Descends into the wrapper
     * when the top level has no email claim of its own.
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    protected function unwrapClaims(array $raw): array
    {
        foreach (array_keys($raw) as $key) {
            if (preg_match('/^(email|mail)$/i', (string) $key)) {
                return $raw;
            }
        }

        foreach (['User', 'user', 'profile', 'Profile', 'attributes', 'RawInfo', 'rawInfo'] as $wrapper) {
            if (is_array($raw[$wrapper] ?? null)) {
                return $raw[$wrapper];
            }
        }

        $nested = array_filter($raw, 'is_array');

        return count($nested) === 1 ? reset($nested) : $raw;
    }

    /**
     * The email address in the claims, and whether the provider said it confirmed it.
     *
     * @param array<string, mixed> $claims
     * @return array{0: string, 1: bool}
     */
    protected function emailFrom(array $claims): array
    {
        $email = '';
        // Only a real email claim. A user name such as preferred_username or
        // upn is set by whoever runs the directory, not confirmed by anyone.
        foreach (['email', 'Email', 'mail', 'Mail'] as $key) {
            if (is_string($claims[$key] ?? null) && str_contains($claims[$key], '@')) {
                $email = trim($claims[$key]);
                break;
            }
        }

        $flag = $claims['email_verified'] ?? $claims['emailVerified'] ?? $claims['EmailVerified'] ?? $claims['IsEmailVerified'] ?? $claims['verified'] ?? null;

        return [$email, $flag === true || $flag === 'true'];
    }

    /**
     * @param array<string, mixed> $claims
     */
    protected function claim(array $claims, string ...$keys): string
    {
        foreach ($keys as $key) {
            if (is_string($claims[$key] ?? null) && trim($claims[$key]) !== '') {
                return trim($claims[$key]);
            }
        }

        return '';
    }

    protected function slugFor(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    }

    protected function issuer(): string
    {
        return rtrim($this->config->getIssuer(), '/');
    }

    /**
     * Sends one request to Zitadel. Returns null on a network error or when
     * Zitadel is not configured.
     *
     * @param array<string, mixed>|null $body
     */
    protected function call(string $method, string $path, ?array $body, string $pat): ?Response
    {
        $issuer = $this->issuer();

        if ($issuer === '' || $pat === '') {
            return null;
        }

        try {
            return $this->fetchStrategy->fetch(new FetchPayload(
                $issuer . $path,
                $body ?? [],
                $method,
                [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $pat,
                ]
            ));
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function isSuccess(Response $response): bool
    {
        return $response->getStatus() >= 200 && $response->getStatus() < 300;
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(?Response $response): array
    {
        if ($response === null) {
            return [];
        }

        try {
            return $response->getJson();
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * @param mixed $value
     * @return array<int, array<string, mixed>>
     */
    protected function listOf($value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
