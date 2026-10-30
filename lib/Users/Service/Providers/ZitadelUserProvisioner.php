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
     * Creates the Zitadel user, with the email confirmed only when the caller
     * says the person proved they own it.
     *
     * @param string $email
     * @param string $password
     * @param bool $emailConfirmed
     * @return IdentityProvisionResult
     */
    protected function createUser(string $email, string $password, bool $emailConfirmed): IdentityProvisionResult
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

        try {
            $response = $this->fetchStrategy->fetch(new FetchPayload(
                $issuer . '/v2/users/human',
                [
                    'username' => $email,
                    'profile' => [
                        'givenName' => $placeholder,
                        'familyName' => $placeholder,
                        'displayName' => $email,
                    ],
                    // With no verification set, Zitadel stores the address
                    // as unconfirmed and emails the owner a code.
                    'email' => $emailConfirmed
                        ? ['email' => $email, 'isVerified' => true]
                        : $this->unconfirmedEmail($email),
                    'password' => [
                        'password' => $password,
                        'changeRequired' => false,
                    ],
                ],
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

        return new EmailConfirmationResult($account['confirmed'] ? EmailConfirmationOutcome::Confirmed : EmailConfirmationOutcome::Unconfirmed);
    }

    /**
     * @inheritDoc
     */
    public function sendEmailConfirmationCode(string $email): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        // Zitadel would send a code to a confirmed address too. There is
        // nothing to confirm, so nothing is sent.
        if ($account['confirmed']) {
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
    public function confirmEmail(string $email, string $code): EmailConfirmationResult
    {
        $account = $this->findAccount($email);

        if ($account instanceof EmailConfirmationResult) {
            return $account;
        }

        if ($account['confirmed']) {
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
            return new EmailConfirmationResult(EmailConfirmationOutcome::Confirmed);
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
     * @return array{id: string, confirmed: bool}|EmailConfirmationResult The account, or NoAccount or Unavailable.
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
                return ['id' => $id, 'confirmed' => ($row['human']['email']['isVerified'] ?? false) === true];
            }
        }

        return new EmailConfirmationResult(EmailConfirmationOutcome::NoAccount, 'no-exact-match');
    }

    /**
     * Calls Zitadel with the management token. Null when it is not configured
     * or could not be reached.
     *
     * @param array<string, mixed>|null $body
     */
    protected function call(string $method, string $path, ?array $body): ?\Siren\Vendor\PHPNomad\Http\Interfaces\Response
    {
        $issuer = rtrim($this->config->getIssuer(), '/');
        $pat = $this->config->getManagementPat();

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
