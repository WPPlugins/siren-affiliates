<?php

namespace Siren\Utilities\Service\Validations;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Utilities\Service\Services\RepairActionService;

/**
 * Confirms that the supplied repair id resolves to a registered
 * {@see \Siren\Utilities\Core\Interfaces\RepairAction}.
 *
 * Lets {@see \Siren\Utilities\Service\Rest\RunRepair} short-circuit unknown
 * ids as a 422 through the standard validation pipeline instead of hand-rolling
 * a 404 inside `getResponse`.
 */
class RepairActionExists implements Validation
{
    protected RepairActionService $repairs;

    public function __construct(RepairActionService $repairs)
    {
        $this->repairs = $repairs;
    }

    public function isValid(string $key, Request $request): bool
    {
        $id = (string) $request->getParam($key);

        if ($id === '') {
            return false;
        }

        return $this->repairs->find($id) !== null;
    }

    public function getErrorMessage(string $key, Request $request): string
    {
        return sprintf('Unknown repair action: %s', (string) $request->getParam($key));
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return [];
    }

    public function getType(): string
    {
        return 'UNKNOWN_REPAIR_ACTION';
    }
}
