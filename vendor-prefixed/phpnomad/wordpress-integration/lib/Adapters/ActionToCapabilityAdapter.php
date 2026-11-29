<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Adapters;

use Siren\Vendor\PHPNomad\Auth\Interfaces\Action;
use Siren\Vendor\PHPNomad\Auth\Models\Action as ActionModel;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;

class ActionToCapabilityAdapter
{
    protected string $prefix = 'siren_action__';

    /**
     * Converts the Action object into a JSON string and prepends with a prefix.
     *
     * @param Action $action The action object.
     *
     * @return string The capability string derived from the given action object.
     */
    public function getCapability(Action $action): string
    {
        return $this->prefix . $action->getAction() . '__' . $action->getTargetType();
    }

    /**
     * Extracts the Action object from a capability string.
     *
     * @param string $capability The capability string.
     *
     * @return Action The action object.
     */
    public function getAction(string $capability): Action
    {
        $action = Str::after($capability, $this->prefix);
        [$action, $targetType] = explode('__', $action);

        return new ActionModel(
            $action,
            $targetType
        );
    }
}