<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Core\Support\ExactEmailAddress;
use Siren\Users\Core\Enums\EmailConfirmationOutcome;
use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\IdentityProvisioner;
use Siren\Users\Core\Interfaces\ZitadelConfigProvider;
use Siren\Users\Core\Models\EmailConfirmationResult;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * Creates human users in a Zitadel instance via its User Service (v2).
 *
 * A single POST /v2/users/human creates the account with an initial password,
 * so the user can authenticate immediately through the Session API that
 * {@see ZitadelIdentityProvider} uses at login.
 *
 * The email is recorded as unconfirmed unless the caller says the person has
 * already proved they own it. For an unconfirmed address Zitadel emails a
 * confirmation code, which is its default when the request sets no
 * verification. Other systems that share this Zitadel instance, such as the
 * website's Cloud plan page, read a confirmed address as proof of who owns a
 * billing account, so an address someone only typed in must never be marked
 * confirmed here.
 *
 * Confirming uses Zitadel's own email codes, through the same token: send a
 * new code with POST /v2/users/{id}/email/send, and check one with
 * POST /v2/users/{id}/email/verify. The link in the email opens the app's
 * confirmation screen when the deployment names one
 * ({@see ZitadelConfigProvider::getEmailConfirmationUrl()}), because the link
 * from the instance settings opens another site's login pages.
 *
 * Requires a service account whose personal access token can WRITE users
 * (e.g. an org ORG_USER_MANAGER) — a stronger grant than the login-only PAT
 * used for credential verification, which is why provisioning reads its own
 * `ZITADEL_MANAGEMENT_PAT` rather than reusing the login PAT.
 *
 * Outcome mapping:
 * - 2xx (user created)                → Created (carries the Zitadel user id)
 * - 409 (username/email already used) → AlreadyExists (idempotent success)
 * - 401/403 (management-token problem) → Unavailable
 * - 5xx / network error / unconfigured → Unavailable
 * - other 4xx (rejected request)       → Unavailable (diagnostic in reason)
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvisioner
 * @see \Siren\Users\Core\Interfaces\ZitadelConfigProvider
 */
class ZitadelUserProvisioner implements IdentityProvisioner
{
    protected FetchStrategy $fetchStrategy;
    protected ZitadelConfigProvider $config;

    public function __construct(FetchStrategy $fetchStrategy, ZitadelConfigProvider $config)
    {
        $this->fetchStrategy = $fetchStrategy;
        $this->config = $config;
    }

    /**
     * @inheritDoc
     */
    public function isAuthoritative(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function provisionUser(string $email, string $password): IdentityProvisionResult
    {
        return $this->createUser($email, $password, false);
    }

    /**
     * @inheritDoc
     */
    public function provisionUserWithConfirmedEmail(string $email, string $password): IdentityProvisionResult
    {
        return $this->createUser($email, $password, true);
    }

    /**
     * @inheritDoc
     */
    public function provisionUserWithoutPassword(string $email): IdentityProvisionResult
    {
        return $this->createUser($email, null, false);
    }

    /**
     * Creates the Zitadel user, with the email confirmed only when the caller
     * says the person proved they own it.
     *
     * @param string $email
     * @param string|null $password Null creates an account with no password.
     * @param bool $emailConfirmed
     * @return IdentityProvisionResult
     */
    protected function createUser(string $email, ?string $password, bool $emailConfirmed): IdentityProvisionResult
    {
        $issuer = rtrim($this->config->getIssuer(), '/');
        $pat = $this->config->getManagementPat();

        if ($issuer === '' || $pat === '') {
            return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'not-configured');
        }

        // Signup never asks for a name. Zitadel still requires a given and a
        // family name, so both hold the email's local part as a placeholder.
        // The display name is set to the address itself. Without it Zitadel
        // joins the two placeholders, and its emails greet people by an
        // invented name such as "santi santi".
        $localPart = strstr($email, '@', true);
        $placeholder = $localPart !== false && $localPart !== '' ? $localPart : $email;

        $account = [
            'username' => $email,
            'profile' => [
                'givenName' => $placeholder,
                'familyName' => $placeholder,
                'displayName' => $email,
            ],
            // With no verification set, Zitadel stores the address as
            // unconfirmed and emails the owner a code.
            'email' => $emailConfirmed
                ? ['email' => $email, 'isVerified' => true]
                : $this->unconfirmedEmail($email),
        ];

        if ($password !== null) {
            $account['password'] = [
                'password' => $password,
                'changeRequired' => false,
            ];
        }

        try {
            $response = $this->fetchStrategy->fetch(new FetchPayload(
                $issuer . '/v2/users/human',
                $account,
                'POST',
                [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $pat,
                ]
            ));
        } catch (\Exception $e) {
            return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, $e->getMessage());
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new IdentityProvisionResult(ProvisionOutcome::Created, $this->extractUserId($response));
        }

        if ($status === 409) {
            return new IdentityProvisionResult(ProvisionOutcome::AlreadyExists);
        }

        if ($status === 400) {
            $rejection = $this->describePasswordRejection($response);

            if ($rejection !== null) {
                return new IdentityProvisionResult(ProvisionOutcome::Rejected, null, $rejection);
            }
        }

        return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'zitadel-http-' . $status);
    }

    /**
     * Reads a 400 from Zitadel and, when it is a refusal of the password
     * under Zitadel's complexity policy, returns a sentence for the person
     * choosing the password. Returns null for any other 400.
     *
     * Zitadel answers with `{"code":3,"message":"...","details":[{"id":"...",
     * "message":"..."}]}`. Depending on version and language settings the
     * message is either a translation key such as
     * `Errors.User.PasswordComplexityPolicy.MinLength` or plain text such as
     * "Password is too short (COMMA-HuJf6)". Both are handled. Text we do not
     * recognize is never passed on, and a general sentence is used instead.
     *
     * @param \Siren\Vendor\PHPNomad\Http\Interfaces\Response $response
     * @return string|null
     */
    protected function describePasswordRejection($response): ?string
    {
        try {
            $body = $response->getJson();
        } catch (\Exception $e) {
            return null;
        }

        $texts = [];

        if (isset($body['message']) && is_string($body['message'])) {
            $texts[] = $body['message'];
        }

        foreach (is_array($body['details'] ?? null) ? $body['details'] : [] as $detail) {
            if (is_array($detail) && isset($detail['message']) && is_string($detail['message'])) {
                $texts[] = $detail['message'];
            }
        }

        $all = strtolower(implode(' ', $texts));

        if (!str_contains($all, 'password')) {
            return null;
        }

        $rules = [
            'The sign-in provider needs a longer password.' => ['minlength', 'too short'],
            'The sign-in provider needs a lowercase letter in the password.' => ['haslower', 'lower letter', 'lowercase'],
            'The sign-in provider needs an uppercase letter in the password.' => ['hasupper', 'upper letter', 'uppercase'],
            'The sign-in provider needs a number in the password.' => ['hasnumber', 'contain number', 'contain a number', 'digit'],
            'The sign-in provider needs a symbol in the password.' => ['hassymbol', 'symbol', 'special character'],
        ];

        foreach ($rules as $sentence => $markers) {
            foreach ($markers as $marker) {
                if (str_contains($all, $marker)) {
                    return $sentence;
                }
            }
        }

        return 'The sign-in provider did not accept that password. Use a longer one with upper and lower case letters, a number and a symbol.';
    }

    /**
     * Pull the created user's id from the Zitadel response body, if present.
     *
     * @param \Siren\Vendor\PHPNomad\Http\Interfaces\Response $response
     * @return string|null
     */
    protected function extractUserId($response): ?string
    {
        try {
            $userId = $response->getJson()['userId'] ?? null;
        } catch (\Exception $e) {
            return null;
        }

        return is_string($userId) && $userId !== '' ? $userId : null;
    }

    /**
     * The email part of a create request for an address nobody has confirmed
     * yet. Zitadel emails a code either way. With a confirmation screen
     * configured, the link in that email opens it.
     *
     * @return array<string, mixed>
     */
    protected function unconfirmedEmail(string $email): array
    {
        $sendCode = $this->sendCodeSettings();

        return $sendCode === null ? ['email' => $email] : ['email' => $email, 'sendCode' => $sendCode];
    }

    /**
     * Where the link in a confirmation email points, as Zitadel's `sendCode`
     * settings, or null to use the link from the instance settings.
     *
     * @return array{urlTemplate: string}|null
     */
    protected function sendCodeSettings(): ?array
    {
        $url = trim($this->config->getEmailConfirmationUrl());

        if ($url === '') {
            return null;
        }

        return ['urlTemplate' => $url . '?account={{.UserID}}&code={{.Code}}'];
    }

    /**
     * @inheritDoc
     */
    public function emailConfirmation(string $email): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        return new EmailConfirmationResult(
            $account['confirmed'] ? EmailConfirmationOutcome::Confirmed : EmailConfirmationOutcome::Unconfirmed,
            null,
            $account['passwordChangedAt']
        );
    }

    /**
     * @inheritDoc
     */
    public function accountState(string $accountId): EmailConfirmationResult
    {
        // Zitadel ids are digits. Anything else never reaches the request path.
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $accountId)) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'malformed-account-id');
        }

        $response = $this->call('GET', '/v2/users/' . rawurlencode($accountId), null);

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'state-network');
        }

        $status = $response->getStatus();

        if ($status === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'state-http-404');
        }

        if ($status < 200 || $status >= 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'state-http-' . $status);
        }

        $human = $this->json($response)['user']['human'] ?? null;
        $email = is_array($human) ? ($human['email'] ?? null) : null;
        $address = is_array($email) ? ($email['email'] ?? null) : null;

        // Zitadel leaves the flag out of the reply while it is false.
        return new EmailConfirmationResult(
            is_array($email) && ($email['isVerified'] ?? false) === true ? EmailConfirmationOutcome::Confirmed : EmailConfirmationOutcome::Unconfirmed,
            null,
            is_array($human) ? $this->timestamp($human['passwordChanged'] ?? null) : null,
            null,
            false,
            is_string($address) && trim($address) !== '' ? trim($address) : null
        );
    }

    /**
     * @inheritDoc
     */
    public function changeUnconfirmedEmail(string $email, string $newEmail): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        // A confirmed address proves who owns the account to every system
        // that shares this instance. It never moves from here.
        if ($account['confirmed']) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
        }

        $taken = $this->findAccount($newEmail);
        if (is_array($taken)) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::AddressTaken, 'new-address-has-account');
        }
        if ($taken->getOutcome() === EmailConfirmationOutcome::Unavailable) {
            return $taken;
        }

        $localPart = strstr($newEmail, '@', true);
        $placeholder = $localPart !== false && $localPart !== '' ? $localPart : $newEmail;

        // The login name and the address move together, since sign-in looks
        // the account up by its address. The names were placeholders from
        // the old address, as signup sets them, so they follow it.
        $response = $this->call('PUT', '/v2/users/human/' . rawurlencode($account['id']), [
            'username' => $newEmail,
            'profile' => [
                'givenName' => $placeholder,
                'familyName' => $placeholder,
                'displayName' => $newEmail,
            ],
            'email' => $this->unconfirmedEmail($newEmail),
        ]);

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'change-network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Sent);
        }

        if ($status === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'change-http-404');
        }

        // Zitadel answers 409 when the login name is already in use.
        if ($status === 409) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::AddressTaken, 'change-http-409');
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'change-http-' . $status);
    }

    /**
     * @inheritDoc
     */
    public function deleteUnconfirmedAccountById(string $accountId, bool $evenConfirmed = false): EmailConfirmationResult
    {
        // Deleting has its own credential. The shared login account never
        // gets delete rights, so without this one nothing is attempted.
        $pat = $this->config->getErasePat();

        if ($pat === '') {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'delete-no-credential');
        }

        $path = '/v2/users/' . rawurlencode($accountId);
        $read = $this->call('GET', $path, null);

        if ($read === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'delete-network');
        }

        if ($read->getStatus() === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'delete-read-http-404');
        }

        if ($read->getStatus() < 200 || $read->getStatus() >= 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'delete-read-http-' . $read->getStatus());
        }

        // Other systems share this instance and trust a confirmed address,
        // unless the caller knows its own signup created this login.
        if (!$evenConfirmed && ($this->json($read)['user']['human']['email']['isVerified'] ?? false) === true) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
        }

        $response = $this->call('DELETE', $path, null, $pat);

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'delete-network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Deleted);
        }

        if ($status === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'delete-http-404');
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'delete-http-' . $status);
    }

    /**
     * @inheritDoc
     */
    public function sendEmailConfirmationCode(string $email, bool $reconfirm = false): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        // Zitadel would send a code to a confirmed address too. There is
        // nothing to confirm, so nothing is sent, unless the caller needs
        // the address proven again.
        if ($account['confirmed'] && !$reconfirm) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
        }

        $response = $this->call(
            'POST',
            '/v2/users/' . rawurlencode($account['id']) . '/email/send',
            ['sendCode' => $this->sendCodeSettings() ?? new \stdClass()]
        );

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'send-network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Sent);
        }

        if ($status === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'send-http-404');
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'send-http-' . $status);
    }

    /**
     * @inheritDoc
     */
    public function confirmEmail(string $email, string $code, bool $reconfirm = false): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        // Zitadel checks a code against a confirmed address too, and the
        // code that confirmed it is spent, so only a newly sent one passes.
        if ($account['confirmed'] && !$reconfirm) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
        }

        return $this->verifyCode($account['id'], $code);
    }

    /**
     * @inheritDoc
     */
    public function confirmEmailForAccount(string $accountId, string $code): EmailConfirmationResult
    {
        // Zitadel ids are digits. Anything else never reaches the request path.
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $accountId)) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'malformed-account-id');
        }

        $result = $this->verifyCode($accountId, $code);

        if ($result->isConfirmed()) {
            return $this->confirmedAccount($accountId, $result);
        }

        if ($result->getOutcome() !== EmailConfirmationOutcome::InvalidCode) {
            return $result;
        }

        // A link opened twice. Zitadel refuses the spent code, but the address
        // is confirmed, which is all the person wanted.
        $response = $this->call('GET', '/v2/users/' . rawurlencode($accountId), null);

        if ($response !== null && $response->getStatus() >= 200 && $response->getStatus() < 300) {
            $verified = $this->json($response)['user']['human']['email']['isVerified'] ?? false;

            if ($verified === true) {
                return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
            }
        }

        return $result;
    }

    /**
     * @inheritDoc
     */
    public function unconfirmedAddress(string $accountId, bool $reconfirm = false): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $accountId)) {
            return null;
        }

        $response = $this->call('GET', '/v2/users/' . rawurlencode($accountId), null);

        if ($response === null || $response->getStatus() < 200 || $response->getStatus() >= 300) {
            return null;
        }

        $email = $this->json($response)['user']['human']['email'] ?? null;
        $address = is_array($email) ? ($email['email'] ?? null) : null;

        if (!is_string($address) || $address === '') {
            return null;
        }

        // Zitadel leaves the flag out of the reply while it is false.
        return $reconfirm || ($email['isVerified'] ?? false) !== true ? trim($address) : null;
    }

    /**
     * @inheritDoc
     */
    public function holdsPassword(string $accountId): ?bool
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $accountId)) {
            return null;
        }

        $response = $this->call('GET', '/v2/users/' . rawurlencode($accountId), null);

        if ($response === null || $response->getStatus() < 200 || $response->getStatus() >= 300) {
            return null;
        }

        $human = $this->json($response)['user']['human'] ?? null;

        if (!is_array($human)) {
            return null;
        }

        // Zitadel leaves `passwordChanged` out of the reply for an account
        // that never had a password, as confirmedAccount() reads it.
        $changed = $human['passwordChanged'] ?? null;

        // A time that is there but unreadable still shows a password was set.
        return $this->timestamp($changed) !== null || $this->unreadableTime($changed);
    }

    /**
     * Whether a Zitadel timestamp is present but cannot be read. A missing
     * or blank one, and the zero time, are not.
     */
    protected function unreadableTime(mixed $value): bool
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return false;
        }

        if (!is_string($value)) {
            return true;
        }

        try {
            new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return true;
        }

        return false;
    }

    /**
     * Adds the address to a confirmation that just spent a code, when the
     * account holds no password. Zitadel leaves `passwordChanged` out of the
     * reply for an account that never had one. An account it cannot read
     * stays a plain confirmation.
     */
    protected function confirmedAccount(string $accountId, EmailConfirmationResult $confirmed): EmailConfirmationResult
    {
        $response = $this->call('GET', '/v2/users/' . rawurlencode($accountId), null);

        if ($response === null || $response->getStatus() < 200 || $response->getStatus() >= 300) {
            return $confirmed;
        }

        $human = $this->json($response)['user']['human'] ?? null;
        $address = is_array($human) ? ($human['email']['email'] ?? null) : null;

        if (!is_string($address) || $address === '' || $this->timestamp($human['passwordChanged'] ?? null) !== null) {
            return $confirmed;
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed, null, null, trim($address), true);
    }

    /**
     * Checks a code against the account's pending confirmation.
     */
    protected function verifyCode(string $accountId, string $code): EmailConfirmationResult
    {
        $code = trim($code);

        // Zitadel's codes are short. An empty or oversized one is wrong
        // without asking.
        if ($code === '' || strlen($code) > 64) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::InvalidCode, 'malformed-code');
        }

        $response = $this->call(
            'POST',
            '/v2/users/' . rawurlencode($accountId) . '/email/verify',
            ['verificationCode' => $code]
        );

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'verify-network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed, null, null, null, true);
        }

        if ($status === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'verify-http-404');
        }

        if ($status === 401 || $status === 403 || $status >= 500) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'verify-http-' . $status);
        }

        // A wrong, replaced, expired or spent code.
        return new EmailConfirmationResult(EmailConfirmationOutcome::InvalidCode, 'verify-http-' . $status);
    }

    /**
     * Finds the Zitadel account whose email is exactly this address.
     *
     * Zitadel's search ignores case by its own Unicode rules, which can pair
     * two different addresses, so only a result whose own address is exactly
     * this one counts, as in {@see ZitadelExternalSignInProvider}.
     *
     * @return array{id: string, confirmed: bool, passwordChangedAt: int|null, active: bool}|EmailConfirmationResult The account, or NoAccount or Unavailable.
     */
    protected function findAccount(string $email): array|EmailConfirmationResult
    {
        $response = $this->call('POST', '/v2/users', [
            'queries' => [[
                'loginNameQuery' => ['loginName' => $email, 'method' => 'TEXT_QUERY_METHOD_EQUALS_IGNORE_CASE'],
            ]],
        ]);

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'search-network');
        }

        $status = $response->getStatus();

        if ($status < 200 || $status >= 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'search-http-' . $status);
        }

        $rows = $this->json($response)['result'] ?? [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = is_array($row) ? ($row['userId'] ?? null) : null;
            $address = is_array($row) ? ($row['human']['email']['email'] ?? null) : null;

            if (is_string($id) && $id !== '' && is_string($address) && ExactEmailAddress::same(trim($address), $email)) {
                // Zitadel leaves the flag out of the reply while it is false.
                return [
                    'id' => $id,
                    'confirmed' => ($row['human']['email']['isVerified'] ?? false) === true,
                    'passwordChangedAt' => $this->timestamp($row['human']['passwordChanged'] ?? null),
                    // Zitadel reports a deactivated account as inactive.
                    'active' => ($row['state'] ?? '') !== 'USER_STATE_INACTIVE',
                ];
            }
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'no-exact-match');
    }

    /**
     * @inheritDoc
     */
    public function deactivateUnconfirmedAccount(string $email): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        // Other systems share this instance and trust a confirmed address.
        if ($account['confirmed']) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
        }

        if (!$account['active']) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Deactivated);
        }

        return $this->changeState($account['id'], 'deactivate', EmailConfirmationOutcome::Deactivated);
    }

    /**
     * @inheritDoc
     */
    public function deactivateAccountById(string $accountId): EmailConfirmationResult
    {
        // Zitadel ids are digits. Anything else never reaches the request path.
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $accountId)) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'malformed-account-id');
        }

        $read = $this->call('GET', '/v2/users/' . rawurlencode($accountId), null);

        if ($read === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'deactivate-network');
        }

        if ($read->getStatus() === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'deactivate-read-http-404');
        }

        if ($read->getStatus() < 200 || $read->getStatus() >= 300) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, 'deactivate-read-http-' . $read->getStatus());
        }

        // Zitadel refuses to deactivate an account that is inactive already.
        if (($this->json($read)['user']['state'] ?? '') === 'USER_STATE_INACTIVE') {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Deactivated);
        }

        return $this->changeState($accountId, 'deactivate', EmailConfirmationOutcome::Deactivated);
    }

    /**
     * @inheritDoc
     */
    public function reactivateAccount(string $email): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        if ($account['active']) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Reactivated);
        }

        return $this->changeState($account['id'], 'reactivate', EmailConfirmationOutcome::Reactivated);
    }

    /**
     * Deactivates or reactivates the account with this Zitadel id.
     */
    protected function changeState(string $accountId, string $action, string $success): EmailConfirmationResult
    {
        // Zitadel reads the body as a JSON object and refuses an empty array.
        $response = $this->call('POST', '/v2/users/' . rawurlencode($accountId) . '/' . $action, '{}');

        if ($response === null) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, $action . '-network');
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new EmailConfirmationResult($success);
        }

        if ($status === 404) {
            return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, $action . '-http-404');
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::Unavailable, $action . '-http-' . $status);
    }

    /**
     * A Zitadel timestamp such as `2026-10-30T12:00:00.123Z` as a Unix
     * timestamp, or null when it is missing or unreadable.
     */
    protected function timestamp(mixed $value): ?int
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $moment = new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return null;
        }

        $seconds = $moment->getTimestamp();

        // Zitadel reports the zero time for an account that never set one.
        return $seconds > 0 ? $seconds : null;
    }

    /**
     * Calls Zitadel with the management token, or another token the caller
     * names. Null when it is not configured or could not be reached.
     *
     * @param array<string, mixed>|string|null $body An array is sent as JSON, a string as it is.
     * @param string|null $pat The token to use, when not the management token.
     */
    protected function call(string $method, string $path, array|string|null $body, ?string $pat = null): ?\Siren\Vendor\PHPNomad\Http\Interfaces\Response
    {
        $issuer = rtrim($this->config->getIssuer(), '/');
        $pat ??= $this->config->getManagementPat();

        if ($issuer === '' || $pat === '') {
            return null;
        }

        try {
            return $this->fetchStrategy->fetch(new FetchPayload(
                $issuer . $path,
                $body,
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

    /**
     * The decoded body, or an empty array when it is not JSON.
     *
     * @return array<string, mixed>
     */
    protected function json(\Siren\Vendor\PHPNomad\Http\Interfaces\Response $response): array
    {
        try {
            return $response->getJson();
        } catch (\Exception $e) {
            return [];
        }
    }
}
