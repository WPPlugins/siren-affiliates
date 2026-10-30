<?php

namespace Siren\Customers\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\StoreRecords\Core\Exceptions\MergeConflictException;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Exceptions\RecordNotReachableException;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Throwable;

/**
 * How the customer routes answer the shared services' refusals: 409 with the
 * merge's open questions, 403 for stores the member can't reach, 404 for a
 * missing customer, 400 for anything else the services refuse.
 *
 * @property Response $response
 * @property LoggerStrategy $logger
 */
trait AnswersCustomerErrors
{
    protected function answerError(Throwable $error): Response
    {
        if ($error instanceof MergeConflictException) {
            return $this->response->setStatus(409)->setJson([
                'error' => ['message' => $error->getMessage(), 'code' => 'merge_conflict'],
                'conflicts' => array_map(fn (MergeConflict $conflict) => $conflict->toArray(), $error->getConflicts()),
            ]);
        }

        if ($error instanceof RecordNotReachableException) {
            return ApiErrorCode::respond($this->response, $error->getMessage(), 403, ApiErrorCode::NOT_PERMITTED);
        }

        if ($error instanceof MergeRefusedException) {
            return $this->response->setError($error->getMessage(), 400);
        }

        if ($error instanceof RecordNotFoundException) {
            return $this->response->setError('That customer doesn\'t exist.', 404);
        }

        if ($error instanceof DatastoreErrorException) {
            $this->logger->logException($error);

            return $this->response->setError('Something went wrong while changing the customer. Try again in a moment.', 500);
        }

        throw $error;
    }

    /**
     * A whole number from a request value, or null.
     *
     * @param mixed $value
     */
    protected static function idOrNull($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * A list of whole numbers from a request value, or null when any isn't one.
     *
     * @param mixed $values
     * @return list<int>|null
     */
    protected static function idsOrNull($values): ?array
    {
        if (!is_array($values) || $values === []) {
            return null;
        }

        $ids = [];

        foreach ($values as $value) {
            $id = self::idOrNull($value);

            if ($id === null) {
                return null;
            }

            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }
}
