<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Middlewares;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class PrepareCheckboxMiddleware implements Middleware
{
    /**
     * @var string[]
     */
    protected array $params;

    public function __construct(string ...$params)
    {
        $this->params = $params;
    }

    public function process(Request $request): void
    {
        foreach($this->params as $param) {
            if($request->hasParam($param) && empty($request->getParam($param))){
                $request->removeParam($param);
            } else{
                $request->setParam($param, []);
            }
        }
    }
}