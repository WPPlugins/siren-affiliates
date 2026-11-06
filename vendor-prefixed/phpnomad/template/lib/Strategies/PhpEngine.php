<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Template\Strategies;

use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;

class PhpEngine implements CanRender {
    /**
     * @inheritDoc
     */
    public function render($templatePath, array $data = []): string {
        $file = Str::append($templatePath, '.php');

        if(!file_exists($file)){
            throw new TemplateNotFound(\esc_html("The provided template $templatePath could not be found"));
        }

        ob_start();
        extract($data);
        require $file;
        $content = ob_get_contents();
        ob_end_clean();
        return $content;
    }
}