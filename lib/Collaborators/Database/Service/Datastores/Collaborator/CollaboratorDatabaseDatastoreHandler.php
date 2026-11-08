<?php

namespace Siren\Collaborators\Database\Service\Datastores\Collaborator;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastoreHandler;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Core\Support\ExactEmailAddress;

class CollaboratorDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorsTable $table,
        CollaboratorAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Collaborator::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function idsWhere(array $conditions, ?string $orderBy = null, string $order = 'ASC'): array
    {
        $this->initiateQuery(null, null, $orderBy, $order)->buildConditions($this->scopedConditions($conditions));

        try {
            $results = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $ids = [];

        foreach ($results as $result) {
            $ids[] = (int) ((array) $result)['id'];
        }

        return $ids;
    }

    /**
     * @inheritDoc
     *
     * Raw column select rather than unscopedWhere(): the Collaborator
     * model doesn't carry orgId (it's a tenant column merged in at the
     * table), and the claim needs exactly the (orgId, id) pairs.
     *
     * The query strategy reports an empty result set by throwing
     * RecordNotFoundException. An email with no collaborator row is the
     * ordinary case here (every admin who is not also a collaborator), so
     * it returns an empty list, as the interface promises.
     *
     * The SQL match runs under the column's collation, utf8mb4_unicode_ci on
     * Siren Cloud, which treats 'casey@exämple.test' and full-width letters
     * as the same address as 'casey@example.test'. That match only narrows
     * the rows. Each one is then compared exactly, ignoring only case and
     * surrounding spaces, so an address that merely looks like another never
     * links the other's collaborators. An address with any non-ASCII byte
     * matches nothing at all.
     */
    public function getOrgIdsWithCollaboratorEmail(string $email): array
    {
        $queryBuilder = (clone $this->serviceProvider->queryBuilder)->reset()->from($this->table);
        $clauseBuilder = (clone $this->serviceProvider->clauseBuilder)->reset()->useTable($this->table);

        $queryBuilder
            ->select('id', 'orgId', 'email')
            ->where($clauseBuilder->andWhere('email', '=', $email));

        try {
            $rows = $this->serviceProvider->queryStrategy->query($queryBuilder);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $pairs = [];
        $wanted = self::comparableAddress($email);

        foreach ($rows as $row) {
            $row = (array) $row;

            if ($wanted === '' || self::comparableAddress((string) ($row['email'] ?? '')) !== $wanted) {
                continue;
            }

            $pairs[(int) $row['orgId']] = (int) $row['id'];
        }

        return $pairs;
    }

    /**
     * An address as the exact comparison sees it: trimmed and lower-cased
     * byte by byte, so only A to Z change. An address holding any byte
     * outside printable ASCII compares as '' and matches nothing, since
     * Unicode case rules fold some letters onto ASCII ones (the Kelvin sign
     * lower-cases to k) and the collation folds accents and widths.
     */
    public static function comparableAddress(string $email): string
    {
        return ExactEmailAddress::comparable(trim($email));
    }
}
