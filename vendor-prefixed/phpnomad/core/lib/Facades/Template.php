<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Core\Facades;

use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;

/**
 * @extends Facade<CanRender>
 */
class Template extends Facade
{
    use WithInstance;

    /**
     * @param string $templatePath
     * @param array $data
     * @return string
     * @throws TemplateNotFound
     */
    public static function render(string $templatePath, array $data = []): string
    {
        return static::instance()->getContainedInstance()->render($templatePath, $data);
    }

    protected function abstractInstance(): string
    {
        return CanRender::class;
    }
}