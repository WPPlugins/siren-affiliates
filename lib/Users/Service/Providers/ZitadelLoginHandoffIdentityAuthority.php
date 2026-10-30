<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Core\Support\ExactEmailAddress;
use Siren\Users\Core\Interfaces\LoginHandoffIdentityAuthority;
use Siren\Users\Core\Interfaces\ZitadelConfigProvider;
use Siren\Users\Service\Exceptions\LoginHandoffRejectedException;
use Siren\Users\Service\Exceptions\SignInRefusedException;

/**
 * Answers the sign-in handoff's questions from Zitadel, with the app's own
 * login token, the one {@see ZitadelIdentityProvider} uses.
 *
 * Confirming an account:
 * 1. GET /v2/users/{id}. The account must be active and its email address
 *    confirmed. That address is the one Siren knows the person by.
 * 2. When the handoff names the website's session, GET /v2/sessions/{id}.
 *    The session must still exist and belong to that account. A session
 *    the person ended by signing out of the website no longer exists, so a
 *    handoff minted before that sign-out is refused.
 *
 * Finding an account: POST /v2/users with a login name query, then only an
 * account whose own address is exactly the one asked about counts, as in
 * {@see ZitadelExternalSignInProvider}.
 *
 * @see \Siren\Users\Service\Services\LoginHandoffService
 */
class ZitadelLoginHandoffIdentityAuthority implements LoginHandoffIdentityAuthority
{
    public function __construct(
        protected FetchStrategy $fetchStrategy,
        protected ZitadelConfigProvider $config
    ) {
    }

    /**
     * @inheritDoc
     */
    public function confirmAccount(string $userId, ?string $sessionId = null): string
    {
        if ($userId === '') {
            throw new LoginHandoffRejectedException('missing-subject');
        }

        $user = $this->reached($this->call('GET', '/v2/users/' . rawurlencode($userId), null));
        if (!$this->isSuccess($user)) {
            throw new LoginHandoffRejectedException(\esc_html('user-lookup-' . $user->getStatus()));
        }

        $account = $this->json($user)['user'] ?? null;
        $account = is_array($account) ? $account : [];

        if (($account['state'] ?? '') !== 'USER_STATE_ACTIVE') {
            throw new LoginHandoffRejectedException('user-not-active');
        }

        $email = $account['human']['email']['email'] ?? null;
        $email = is_string($email) ? trim($email) : '';
        if ($email === '' || ExactEmailAddress::comparable($email) === '') {
            throw new LoginHandoffRejectedException('unusable-email');
        }

        if (($account['human']['email']['isVerified'] ?? false) !== true) {
            throw new LoginHandoffRejectedException('unverified-email');
        }

        if ($sessionId !== null && $sessionId !== '') {
            $session = $this->reached($this->call('GET', '/v2/sessions/' . rawurlencode($sessionId), null));
            if ($session->getStatus() === 404) {
                throw new LoginHandoffRejectedException('session-not-found');
            }
            if (!$this->isSuccess($session)) {
                throw new LoginHandoffRejectedException(\esc_html('session-lookup-' . $session->getStatus()));
            }

            $sessionUser = $this->json($session)['session']['factors']['user']['id'] ?? null;
            if (!is_string($sessionUser) || !hash_equals($userId, $sessionUser)) {
                throw new LoginHandoffRejectedException('session-user-mismatch');
            }
        }

        return $email;
    }

    /**
     * @inheritDoc
     */
    public function findAccountId(string $email): ?string
    {
        $email = trim($email);
        if ($email === '' || ExactEmailAddress::comparable($email) === '') {
            return null;
        }

        $found = $this->reached($this->call('POST', '/v2/users', [
            'queries' => [[
                'loginNameQuery' => ['loginName' => $email, 'method' => 'TEXT_QUERY_METHOD_EQUALS_IGNORE_CASE'],
            ]],
        ]));
        if (!$this->isSuccess($found)) {
            throw $this->unavailable();
        }

        $results = $this->json($found)['result'] ?? null;
        foreach (is_array($results) ? $results : [] as $result) {
            if (!is_array($result)) {
                continue;
            }

            $id = $result['userId'] ?? null;
            $address = $result['human']['email']['email'] ?? null;
            if (is_string($id) && $id !== '' && is_string($address) && ExactEmailAddress::same(trim($address), $email)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * The response, when Zitadel answered it.
     *
     * @throws SignInRefusedException When the request never reached Zitadel or Zitadel failed.
     */
    protected function reached(?Response $response): Response
    {
        if ($response === null || $response->getStatus() >= 500) {
            throw $this->unavailable();
        }

        return $response;
    }

    protected function unavailable(): SignInRefusedException
    {
        return new SignInRefusedException(
            'Sign-in is unavailable right now. Please try again shortly.',
            SignInRefusedException::REASON_PROVIDER_UNAVAILABLE
        );
    }

    /**
     * Sends one request to Zitadel with the login token. Returns null on a
     * network error or when Zitadel is not configured.
     *
     * @param array<string, mixed>|null $body
     */
    protected function call(string $method, string $path, ?array $body): ?Response
    {
        $issuer = rtrim($this->config->getIssuer(), '/');
        $pat = $this->config->getLoginPat();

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
    protected function json(Response $response): array
    {
        try {
            return $response->getJson();
        } catch (\Exception $e) {
            return [];
        }
    }
}
