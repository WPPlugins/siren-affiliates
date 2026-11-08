<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Middleware;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class SetTypeMiddleware implements Middleware
{
    protected string $type;
    protected string $field;

    /**
     * @param string $field
     * @param BasicTypes::* $type
     */
    public function __construct(string $field, string $type)
    {
        $this->field = $field;
        $this->type = $type;
    }

    public function process(Request $request): void
    {
        $param = $request->getParam($this->field);

        if ($param !== null) {
            settype($param, $this->type);
            $request->setParam($this->field, $param);
        }
    }
}