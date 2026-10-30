<?php

namespace Siren\Products\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\StoreRecords\Core\Exceptions\MergeConflictException;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Exceptions\RecordNotReachableException;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Throwable;

/**
 * How the product routes answer a refusal: 422 over the owner cap or for a
 * merge Siren refuses, 409 with the open questions for a merge that needs
 * answers, 403 for a merge or split that reaches a store the member can't,
 * 404 for a missing product, 500 for a failed write.
 *
 * @property Response $response
 * @property LoggerStrategy $logger
 */
trait AnswersProductErrors
{
    protected function answerError(Throwable $error): Response
    {
        if ($error instanceof TooManyProductOwnersException) {
            return $this->response->setError($error->getMessage(), 422);
        }

        if ($error instanceof MergeConflictException) {
            return $this->response->setJson(['error' => [
                'message' => $error->getMessage(),
                'context' => [
                    'type' => 'merge_conflict',
                    'conflicts' => array_map(fn (MergeConflict $conflict) => $conflict->toArray(), $error->getConflicts()),
                ],
            ]])->setStatus(409);
        }

        if ($error instanceof RecordNotReachableException) {
            return $this->response->setError('You can\'t change products sold on stores you can\'t reach.', 403);
        }

        if ($error instanceof MergeRefusedException) {
            return $this->response->setError($error->getMessage(), 422);
        }

        if ($error instanceof RecordNotFoundException) {
            return $this->response->setError('That product doesn\'t exist.', 404);
        }

        if ($error instanceof DatastoreErrorException) {
            $this->logger->logException($error);

            return $this->response->setError('Something went wrong while changing the product. Try again in a moment.', 500);
        }

        throw $error;
    }

    /**
     * A whole number of 1 or more from a request value, or null.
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
     * The collaborator ids a request names, each once.
     *
     * @param mixed $raw
     * @return list<int>|null Null when the value is not a list of ids.
     */
    protected static function ownerIdsOrNull($raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }

        $ids = [];
        foreach ($raw as $value) {
            $id = self::idOrNull($value);

            if ($id === null) {
                return null;
            }

            $ids[$id] = $id;
        }

        return array_values($ids);
    }
}
