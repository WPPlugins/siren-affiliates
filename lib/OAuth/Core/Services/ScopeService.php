<?php

namespace Siren\OAuth\Core\Services;

/**
 * The scope vocabulary of Siren's OAuth provider, and the matching rules
 * token consumers enforce.
 *
 * Scopes are `{resource}:{operation}` pairs with per-resource wildcards
 * (`connect:*`) and a full wildcard (`*`) reserved for trusted first-party
 * clients. Anonymous dynamic registration can never ask for `*`, so a client
 * holds it only when an operator registered it by hand. The vocabulary is
 * deliberately small and grows with the surfaces that consume it: site
 * connections now, migration next, the collaborator dashboard scopes when
 * the portal ships.
 *
 * Some operations are explicit only: no wildcard grants them, the full `*`
 * included, so a token holds one only when the client asked for it by name and
 * an admin saw it on the consent screen. `connect:webhooks` and the two record
 * scopes are explicit only, because existing connections were consented as
 * `connect:*` before they existed. A client registered for the wildcard may
 * still ask for an explicit scope.
 *
 * `connect:records:read` lets a connected site read its organization's
 * records, and `connect:records:write` lets it change the records a person
 * manages. Neither implies the other.
 */
class ScopeService
{
    /** @var array<string, string[]> resource => operations */
    protected const RESOURCES = [
        // A WordPress site's link to its SaaS organization: read status,
        // forward engine events, run a migration, and manage the webhook
        // subscription that sends its own Property's events back to it.
        // The record scopes let its datastores read the org's records and
        // change the ones a person manages.
        'connect' => ['read', 'ingest', 'migrate', 'webhooks', 'records:read', 'records:write'],
    ];

    /** Scopes a resource wildcard does not grant. See the class description. */
    protected const EXPLICIT_ONLY = ['connect:webhooks', 'connect:records:read', 'connect:records:write'];

    /**
     * Whether a grant or a registration holds the full `*` scope.
     *
     * Only an operator registers a client for `*`, for one of Siren's own
     * apps. Such a client is never a connected site: every surface a
     * connected site uses refuses its tokens, though `*` would satisfy their
     * scopes, so a full-access grant can never stand in for a WordPress site.
     *
     * @param string[] $scopes
     */
    public function holdsFullAccess(array $scopes): bool
    {
        return in_array('*', $scopes, true);
    }

    /**
     * Whether every required scope is satisfied by the granted set.
     *
     * @param string[] $required
     * @param string[] $granted
     */
    public function satisfies(array $required, array $granted): bool
    {
        foreach ($required as $scope) {
            if (!$this->hasScopeMatch($scope, $granted)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The scopes a consent or device authorization grants: those requested
     * that the client's registration allows. A request that names no scope
     * asks for what the client registered, or for the default scopes when it
     * registered none.
     *
     * The registration is a ceiling, so a client registered for `connect:*`
     * may ask for `connect:webhooks` by name. A client with no registration is
     * held to the registrable scopes, so it can never reach `*`. A client
     * already registered for `*` keeps it. The consent screen shows the result
     * of this method, so the admin sees each scope before it is granted.
     *
     * @param string[] $requested
     * @param string[] $registered
     * @return string[]
     */
    public function grantable(array $requested, array $registered): array
    {
        if ($requested === []) {
            $requested = $registered !== [] ? $registered : $this->getDefaultScopes();
        }

        $ceiling = $registered !== [] ? $registered : $this->getRegistrableScopes();

        return array_values(array_unique(array_filter(
            $requested,
            fn(string $scope): bool => $this->isValidScope($scope) && $this->withinRegistration($scope, $ceiling)
        )));
    }

    /**
     * Every concrete scope the provider can grant, wildcards included.
     *
     * @return string[]
     */
    public function getAllScopes(): array
    {
        $scopes = ['*'];

        foreach (self::RESOURCES as $resource => $operations) {
            $scopes[] = "{$resource}:*";
            foreach ($operations as $operation) {
                $scopes[] = "{$resource}:{$operation}";
            }
        }

        return $scopes;
    }

    /**
     * What an anonymous dynamic registration may hold: the resource
     * wildcards, never the full `*` — that one stays reserved for
     * trusted first-party clients granted by hand.
     *
     * @return string[]
     */
    public function getRegistrableScopes(): array
    {
        return array_values(array_filter($this->getAllScopes(), static fn (string $scope) => $scope !== '*'));
    }

    /**
     * Whether an anonymous dynamic registration may ask for a scope. The full
     * `*` is never registrable, and neither is a scope outside the vocabulary.
     */
    public function isRegistrable(string $scope): bool
    {
        return in_array($scope, $this->getRegistrableScopes(), true);
    }

    /**
     * What a client gets when it names no scope: the registrable scopes a
     * wildcard grants. Explicit scopes are left out, because a client holds
     * one only when it asked for it by name.
     *
     * @return string[]
     */
    public function getDefaultScopes(): array
    {
        return array_values(array_filter(
            $this->getRegistrableScopes(),
            static fn (string $scope) => !in_array($scope, self::EXPLICIT_ONLY, true)
        ));
    }

    public function isValidScope(string $scope): bool
    {
        if ($scope === '*') {
            return true;
        }

        $parts = explode(':', $scope, 2);
        if (count($parts) !== 2) {
            return false;
        }

        [$resource, $operation] = $parts;
        $operations = self::RESOURCES[$resource] ?? null;

        return $operations !== null && ($operation === '*' || in_array($operation, $operations, true));
    }

    /**
     * @param string[] $granted
     */
    protected function hasScopeMatch(string $required, array $granted): bool
    {
        if (in_array($required, $granted, true)) {
            return true;
        }

        // Explicit scopes are checked before any wildcard, the full `*`
        // included, so only a grant that names them holds them.
        if (in_array($required, self::EXPLICIT_ONLY, true)) {
            return false;
        }

        if (in_array('*', $granted, true)) {
            return true;
        }

        $parts = explode(':', $required, 2);
        if (count($parts) === 2 && in_array($parts[0] . ':*', $granted, true)) {
            return true;
        }

        return false;
    }

    /**
     * Whether a client's registration allows it to ask for a scope. Unlike
     * {@see hasScopeMatch()}, a resource wildcard here covers every operation
     * of its resource, explicit ones included.
     *
     * @param string[] $registered
     */
    protected function withinRegistration(string $scope, array $registered): bool
    {
        if (in_array($scope, $registered, true) || in_array('*', $registered, true)) {
            return true;
        }

        $parts = explode(':', $scope, 2);

        return count($parts) === 2 && in_array($parts[0] . ':*', $registered, true);
    }
}
