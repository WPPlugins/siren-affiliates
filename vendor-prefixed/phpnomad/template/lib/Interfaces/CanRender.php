<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Template\Interfaces;

use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateException;

interface CanRender {
    /**
     * Renders a template with provided data.
     *
     * @param string $templatePath Path to the template file.
     * @param array $data Associative array of data to be used in the template.
     * @return string Rendered output as a string.
     * @throws TemplateException
     */
    public function render(string $templatePath, array $data = []): string;
}
