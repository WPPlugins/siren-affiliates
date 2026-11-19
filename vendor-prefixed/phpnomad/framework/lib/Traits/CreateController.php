<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Traits;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

trait CreateController
{
    protected Response $response;
    protected Datastore $datastore;
    protected ModelAdapter $adapter;
    protected LoggerStrategy $logger;

    /**
     * Builds the attributes used to create the record
     *
     * @param Request $request
     * @return array
     */
    abstract protected function buildAttributes(Request $request): array;

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        try {
            $record = $this->datastore->create($this->buildAttributes($request));
            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(201);
        } catch (DuplicateEntryException $e) {
            $this->response
                ->setError('Duplicate entry.', 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response
                ->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }
}