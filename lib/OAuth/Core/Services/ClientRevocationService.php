<?php

namespace Siren\OAuth\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces\OAuthClientRevocationDatastore;
use Siren\OAuth\Core\Models\OAuthClientRevocation;

/**
 * Cuts one OAuth client off from one organization, and answers whether it
 * is cut off.
 *
 * Revoking a client outright would also cut it off from every other org
 * that approved it, so a disconnect records the client and org pair
 * instead. Every surface a connected site reaches checks the pair: event
 * ingest, the connector routes, and webhook delivery. Access tokens minted
 * before the revocation stay refused for their whole life, even after an
 * admin approves the client in that org again.
 */
class ClientRevocationService
{
    public function __construct(protected OAuthClientRevocationDatastore $revocations)
    {
    }

    /**
     * Cuts the client off from the org, starting now.
     *
     * @throws DatastoreErrorException
     */
    public function revoke(string $clientId, int $orgId): void
    {
        $now = (new DateTime())->format('Y-m-d H:i:s');
        $existing = $this->find($clientId, $orgId);

        if ($existing === null) {
            $this->revocations->create([
                'clientId' => $clientId,
                'orgId' => $orgId,
                'revokedAt' => $now,
                'reauthorizedAt' => null,
            ]);

            return;
        }

        $this->update($existing->getId(), ['revokedAt' => $now, 'reauthorizedAt' => null]);
    }

    /**
     * Lifts the cut-off because an admin of the org approved the client
     * again. Tokens minted before the revocation stay refused.
     *
     * @throws DatastoreErrorException
     */
    public function reauthorize(string $clientId, int $orgId): void
    {
        $existing = $this->find($clientId, $orgId);

        if ($existing !== null && $existing->isInForce()) {
            $this->update($existing->getId(), ['reauthorizedAt' => (new DateTime())->format('Y-m-d H:i:s')]);
        }
    }

    /**
     * Whether the client is cut off from the org right now.
     *
     * @throws DatastoreErrorException
     */
    public function isRevoked(string $clientId, int $orgId): bool
    {
        return $this->find($clientId, $orgId)?->isInForce() ?? false;
    }

    /**
     * When an admin of the org last approved the client again after a
     * cut-off, or null when it was never cut off or still is. Tokens from
     * before then belong to the connection that was cut off.
     *
     * @throws DatastoreErrorException
     */
    public function reauthorizedAt(string $clientId, int $orgId): ?DateTime
    {
        return $this->find($clientId, $orgId)?->getReauthorizedAt();
    }

    /**
     * Whether an access token the client holds for the org is refused: the
     * pair is cut off, or the token was minted before an admin of the org
     * approved the client again.
     *
     * @param int|null $issuedAt The token's `iat`. A token without one counts as old.
     * @throws DatastoreErrorException
     */
    public function isTokenRevoked(string $clientId, int $orgId, ?int $issuedAt): bool
    {
        $revocation = $this->find($clientId, $orgId);

        if ($revocation === null) {
            return false;
        }

        if ($revocation->isInForce()) {
            return true;
        }

        // Only tokens minted at or after the re-approval are new. Comparing
        // with the re-approval rather than the revocation keeps a token
        // minted in the same second as both on the right side, since both
        // times are stored to the second.
        $reauthorizedAt = $revocation->getReauthorizedAt();

        return $issuedAt === null || $reauthorizedAt === null || $issuedAt < $reauthorizedAt->getTimestamp();
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function find(string $clientId, int $orgId): ?OAuthClientRevocation
    {
        /** @var array<int, mixed> $rows */
        $rows = $this->revocations->andWhere([
            ['column' => 'clientId', 'operator' => '=', 'value' => $clientId],
            ['column' => 'orgId', 'operator' => '=', 'value' => $orgId],
        ], 1);

        $row = $rows[0] ?? null;

        return $row instanceof OAuthClientRevocation ? $row : null;
    }

    /**
     * @param array<string, mixed> $attributes
     * @throws DatastoreErrorException
     */
    protected function update(int $id, array $attributes): void
    {
        try {
            $this->revocations->update($id, $attributes);
        } catch (RecordNotFoundException $e) {
            // The row already holds these values.
        }
    }
}
