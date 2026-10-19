<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Users\Core\Enums\ProvisionOutcome;
use Siren\Users\Core\Interfaces\IdentityProvisioner;
use Siren\Users\Core\Interfaces\ZitadelConfigProvider;
use Siren\Users\Core\Models\IdentityProvisionResult;

/**
 * Creates human users in a Zitadel instance via its User Service (v2).
 *
 * A single POST /v2/users/human creates the account with an initial password
 * and a verified email, so the user can authenticate immediately through the
 * Session API that {@see ZitadelIdentityProvider} uses at login.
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
        $issuer = rtrim($this->config->getIssuer(), '/');
        $pat = $this->config->getManagementPat();

        if ($issuer === '' || $pat === '') {
            return new IdentityProvisionResult(ProvisionOutcome::Unavailable, null, 'not-configured');
        }

        // Derive a non-empty display name from the email local part; the user can
        // refine it later. Zitadel requires givenName/familyName to be present.
        $localPart = strstr($email, '@', true);
        $displayName = $localPart !== false && $localPart !== '' ? $localPart : $email;

        try {
            $response = $this->fetchStrategy->fetch(new FetchPayload(
                $issuer . '/v2/users/human',
                [
                    'username' => $email,
                    'profile' => [
                        'givenName' => $displayName,
                        'familyName' => $displayName,
                    ],
                    'email' => [
                        'email' => $email,
                        'isVerified' => true,
                    ],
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
}
