<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Template\Services;

use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateException;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;

class RenderService
{
    protected CanRender $canRender;
    protected CanResolvePaths $pathResolver;

    public function __construct(CanResolvePaths $canResolvePaths, CanRender $render)
    {
        $this->pathResolver = $canResolvePaths;
        $this->canRender = $render;
    }

    /**
     * @param $template
     * @param array $data
     * @return string
     * @throws TemplateException
     */
    public function render($template, array $data = []): string
    {
        return $this->canRender->render($this->pathResolver->getPath($template), $data);
    }
}
