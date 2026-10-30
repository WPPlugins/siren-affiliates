<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Users\Core\Enums\EntitlementStatus;
use Siren\Users\Core\Interfaces\EntitlementProvider;
use Siren\Users\Core\Interfaces\EntitlementServiceConfigProvider;
use Siren\Users\Core\Models\EntitlementCheck;

/**
 * Checks entitlements against the Siren auth service
 * (auth.sirenaffiliates.com) over HTTP.
 *
 * A single GET {base}/v1/entitlements call with a service bearer token
 * answers the only question the gate needs: does this account/org hold an
 * active Siren subscription? Keyed by `?email=` (the login gate, person not
 * yet in an org) or `?org_ref=` (a caller that already knows its org).
 *
 * Expected 200 response body:
 * {"email":"x@y.com","status":"active"|"lapsed"|"none","entitlements":["essentials","plus"]}
 *
 * Never throws. ANY transport failure, non-200 status, or unparseable body
 * maps to Unavailable with a diagnostic reason. What Unavailable MEANS is the
 * caller's policy, and the two callers diverge deliberately: the login gate
 * ({@see \Siren\Users\Service\Services\AuthService::enforceEntitlement}) fails
 * CLOSED — access is license-gated, an outage must not grant entry — while the
 * usage-threshold path ({@see \Siren\SaaS\EngineActivity\UsageThresholdAnnouncer})
 * fails OPEN, treating an unknown allowance as "don't warn / don't bill" so an
 * outage never over-charges.
 *
 * @see \Siren\Users\Core\Interfaces\EntitlementProvider
 * @see \Siren\Users\Core\Interfaces\EntitlementServiceConfigProvider
 * @see \Siren\Users\Service\Services\AuthService
 */
class HttpEntitlementProvider implements EntitlementProvider
{
    protected FetchStrategy $fetchStrategy;
    protected EntitlementServiceConfigProvider $config;

    protected ?LoggerStrategy $logger;

    public function __construct(
        FetchStrategy $fetchStrategy,
        EntitlementServiceConfigProvider $config,
        ?LoggerStrategy $logger = null
    ) {
        $this->logger = $logger;
        $this->fetchStrategy = $fetchStrategy;
        $this->config = $config;
    }

    /**
     * @inheritDoc
     */
    public function check(string $email): EntitlementCheck
    {
        return $this->request('email=' . rawurlencode($email));
    }

    /**
     * @inheritDoc
     */
    public function checkByOrgRef(string $orgRef): EntitlementCheck
    {
        return $this->request('org_ref=' . rawurlencode($orgRef));
    }

    /**
     * Runs one entitlement lookup against the auth service.
     *
     * Both keys (email, org_ref) hit the same endpoint and share the same
     * fail-closed handling — only the query string differs. Never throws: any
     * transport failure, non-200, or unparseable body maps to Unavailable.
     *
     * @param string $query The already-encoded query string (no leading '?').
     */
    protected function request(string $query): EntitlementCheck
    {
        $baseUrl = rtrim($this->config->getBaseUrl(), '/');
        $token = $this->config->getServiceToken();

        if ($baseUrl === '' || $token === '') {
            return new EntitlementCheck(EntitlementStatus::Unavailable, [], 'not-configured');
        }

        try {
            $response = $this->fetchStrategy->fetch(new FetchPayload(
                $baseUrl . '/v1/entitlements?' . $query,
                null,
                'GET',
                [
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $token,
                ]
            ));
        } catch (\Exception $e) {
            return new EntitlementCheck(EntitlementStatus::Unavailable, [], $e->getMessage());
        }

        $status = $response->getStatus();

        if ($status !== 200) {
            return new EntitlementCheck(EntitlementStatus::Unavailable, [], 'entitlements-http-' . $status);
        }

        try {
            $json = $response->getJson();
        } catch (\Exception $e) {
            return new EntitlementCheck(EntitlementStatus::Unavailable, [], 'unparseable-body');
        }

        $reported = (string) ($json['status'] ?? '');

        if (!in_array($reported, [EntitlementStatus::Active, EntitlementStatus::Lapsed, EntitlementStatus::None], true)) {
            return new EntitlementCheck(EntitlementStatus::Unavailable, [], 'unexpected-status:' . $reported);
        }

        // An active answer with no entitlements list, or one that is not a
        // list, is a fault in the service's reply. Reading it as "active with
        // nothing" would lock a paying org into the no-plan view, so it is
        // treated as an outage and refused the way one is.
        if ($reported === EntitlementStatus::Active && !is_array($json['entitlements'] ?? null)) {
            $this->logger?->error('[entitlements] Active answer without a valid entitlements list.', [
                'entitlementsType' => get_debug_type($json['entitlements'] ?? null),
            ]);

            return new EntitlementCheck(EntitlementStatus::Unavailable, [], 'malformed-entitlements');
        }

        $trialPeriodEnd = $json['trial_period_end'] ?? null;

        return new EntitlementCheck(
            $reported,
            $this->parseEntitlements($json),
            null,
            $this->parseLapsedBillingTypes($json),
            is_string($trialPeriodEnd) && $trialPeriodEnd !== '' ? $trialPeriodEnd : null
        );
    }

    /**
     * @inheritDoc
     *
     * Authoritative: the auth service's reported entitlements are the truth
     * about what the account may use, so downstream capability checks enforce
     * the list.
     */
    public function isAuthoritative(): bool
    {
        return true;
    }

    /**
     * Extracts the entitlement identifiers from the response body.
     *
     * Tolerates a missing or malformed `entitlements` field — the gate only
     * depends on `status`, so a bad list degrades to an empty one rather
     * than failing the check.
     *
     * @param array<string, mixed> $json Decoded response body.
     * @return string[]
     */
    protected function parseEntitlements(array $json): array
    {
        $entitlements = $json['entitlements'] ?? [];

        if (!is_array($entitlements)) {
            return [];
        }

        $result = [];

        foreach ($entitlements as $entitlement) {
            if (is_string($entitlement) && $entitlement !== '') {
                $result[] = $entitlement;
            }
        }

        return $result;
    }

    /**
     * Extracts the lapsed billing types from the response body.
     *
     * Tolerates the field being absent (older auth-service deployments) or
     * malformed — the gate only depends on `status`, and a missing list just
     * means the lapse can't be attributed to a trial.
     *
     * @param array<string, mixed> $json Decoded response body.
     * @return string[]
     */
    protected function parseLapsedBillingTypes(array $json): array
    {
        $types = $json['lapsed_billing_types'] ?? [];

        if (!is_array($types)) {
            return [];
        }

        $result = [];

        foreach ($types as $type) {
            if (is_string($type) && $type !== '') {
                $result[] = $type;
            }
        }

        return $result;
    }
}
