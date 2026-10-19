<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Users\Core\Enums\IdentityOutcome;
use Siren\Users\Core\Interfaces\IdentityProvider;
use Siren\Users\Core\Interfaces\ZitadelConfigProvider;
use Siren\Users\Core\Models\IdentityVerification;

/**
 * Verifies credentials against a Zitadel instance via its headless Session API.
 *
 * A single POST /v2/sessions call with a user + password check answers the
 * only question the auth flow needs: are these credentials valid with the
 * identity authority? Unlike the full OIDC flow, no auth request, PKCE, or
 * token exchange is required because Siren issues its own JWTs after identity
 * is established.
 *
 * Requires a Zitadel service account holding the IAM_LOGIN_CLIENT role; its
 * personal access token drives the Session API (least privilege — it cannot
 * administer the instance).
 *
 * Zitadel is AUTHORITATIVE: when configured, it is the sole source of truth
 * for credentials — local password hashes are never consulted, and a Zitadel
 * outage means logins are unavailable rather than silently downgraded.
 *
 * Outcome mapping (diagnostic detail; none of these fall back to local):
 * - 2xx (session created)          → Verified
 * - 404 (unknown login name)       → NoAccount
 * - 401/403 (service-account auth) → Unavailable (our PAT problem, not the user's)
 * - 5xx / network error            → Unavailable
 * - other 4xx (failed check)       → Rejected
 *
 * @see \Siren\Users\Core\Interfaces\IdentityProvider
 * @see \Siren\Users\Core\Interfaces\ZitadelConfigProvider
 */
class ZitadelIdentityProvider implements IdentityProvider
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
    public function verifyCredentials(string $email, string $password): IdentityVerification
    {
        $issuer = rtrim($this->config->getIssuer(), '/');
        $pat = $this->config->getLoginPat();

        if ($issuer === '' || $pat === '') {
            return new IdentityVerification(IdentityOutcome::Unavailable, 'not-configured');
        }

        try {
            $response = $this->fetchStrategy->fetch(new FetchPayload(
                $issuer . '/v2/sessions',
                [
                    'checks' => [
                        'user' => ['loginName' => $email],
                        'password' => ['password' => $password],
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
            return new IdentityVerification(IdentityOutcome::Unavailable, $e->getMessage());
        }

        $status = $response->getStatus();

        if ($status >= 200 && $status < 300) {
            return new IdentityVerification(IdentityOutcome::Verified);
        }

        if ($status === 404) {
            return new IdentityVerification(IdentityOutcome::NoAccount);
        }

        if ($status === 401 || $status === 403 || $status >= 500) {
            return new IdentityVerification(IdentityOutcome::Unavailable, 'zitadel-http-' . $status);
        }

        return new IdentityVerification(IdentityOutcome::Rejected, $this->rejectionReason($response));
    }

    /**
     * @inheritDoc
     */
    public function isAuthoritative(): bool
    {
        return true;
    }

    /**
     * Derives a diagnostic rejection reason from the Zitadel error body.
     *
     * Distinguishes an account whose password was never initialized from a
     * plain wrong password, mirroring the message heuristics validated in the
     * novatorius-website Zitadel flow. Diagnostic only — both reasons reject.
     *
     * @param \Siren\Vendor\PHPNomad\Http\Interfaces\Response $response
     * @return string
     */
    protected function rejectionReason($response): string
    {
        try {
            $message = (string) ($response->getJson()['message'] ?? '');
        } catch (\Exception $e) {
            $message = '';
        }

        if (preg_match('/no password|password not set|initial|not.*set/i', $message)) {
            return 'needs-password-set';
        }

        return 'bad-credentials';
    }
}
