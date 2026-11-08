<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class RecordExistsMiddleware implements Middleware
{
    protected Datastore $datastore;
    protected string $key;

    public function __construct(Datastore $datastore, string $key)
    {
        $this->datastore = $datastore;
        $this->key = $key;
    }

    public function process(Request $request): void
    {
        try {
            $this->datastore->findBy($this->key, $request->getParam($this->key));
        } catch (RecordNotFoundException $e) {
            throw new RestException('The specified record does not exist.', [
                'identifier' => $this->key,
                'value' => $request->getParam($this->key)
            ], 404);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Something went wrong when validating the record.', [
                'identifier' => $this->key,
                'value' => $request->getParam($this->key)
            ], 500);
        }
    }
}