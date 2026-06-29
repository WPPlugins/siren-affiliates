<?php

namespace Siren\Utilities\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Utilities\Service\Services\RepairActionService;

/**
 * Filters incoming repair-action params to the names declared by the
 * resolved {@see \Siren\Utilities\Core\Interfaces\RepairAction::getArgs()}
 * schema. The filtered array is stashed on the request under the
 * {@see ARGS_PARAM} key so the controller can pick it up and pass it
 * straight to the action.
 *
 * The per-action arg schema is dynamic (each repair declares its own), so
 * filtering can't live in the static `HasValidations` layer. Running it
 * here keeps {@see \Siren\Utilities\Service\Rest\RunRepair::getResponse()}
 * to a single-line dispatch.
 */
class FilterRepairArgsMiddleware implements Middleware
{
    public const ARGS_PARAM = '_repairArgs';

    public function __construct(
        protected RepairActionService $repairs,
    ) {
    }

    public function process(Request $request): void
    {
        $id = (string) $request->getParam('id');
        // The RepairActionExists validation has already confirmed the action
        // resolves; this is defence against test setups that skip validation.
        $action = $this->repairs->find($id);
        if ($action === null) {
            $request->setParam(self::ARGS_PARAM, []);
            return;
        }

        $args = [];
        foreach (array_keys($action->getArgs()) as $name) {
            $value = $request->getParam((string) $name);
            if ($value !== null) {
                $args[(string) $name] = $value;
            }
        }

        $request->setParam(self::ARGS_PARAM, $args);
    }
}
