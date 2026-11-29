<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Abstracts;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\RestActionEvent;

abstract class ModelRestActionEvent implements RestActionEvent
{
    protected Response $response;
    protected static string $model;
    protected string $action;
    protected Request $request;

    /**
     * @param ActionTypes::*&string $action
     * @param Request $request
     * @param Response $response
     */
    public function __construct(string $action, Request $request, Response $response)
    {
        $this->action = $action;
        $this->request = $request;
        $this->response = $response;
    }

    public static function getId(): string
    {
        return static::$model . '_model_rest_action_initiated';
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    public function getAction(): string
    {
        return $this->action;
    }
}