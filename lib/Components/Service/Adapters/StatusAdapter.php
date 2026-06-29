<?php

namespace Siren\Components\Service\Adapters;

use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateNotFound;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Components\Core\Models\Status;

/**
 * Adapts Status components for rendering.
 */
class StatusAdapter
{
    public function __construct(
        protected CanRender $template,
        protected CanResolvePaths $pathResolver
    ) {}

    /**
     * Renders a status component.
     *
     * @param Status $status The status component to render
     * @return string|null The rendered content, or null if template not found
     */
    public function render(Status $status): ?string
    {
        $path = "core::public/components/status";

        try {
            return $this->template->render(
                $this->pathResolver->getPath($path),
                ['status' => $status]
            );
        } catch (TemplateNotFound $e) {
            return null;
        }
    }
}
