<?php

namespace Siren\Utilities\Core\Models;

/**
 * A link inside an admin notice, to a screen of the Siren admin app.
 *
 * The path is the app's own route, such as `/programs/12`. Siren Cloud
 * opens it as it is. WordPress opens it on the Siren admin page its first
 * segment names, so `/programs/12` opens on the Programs page.
 */
final class AdminNoticeLink
{
    public function __construct(
        public readonly string $label,
        public readonly string $path
    ) {
    }

    /**
     * @return array{label: string, path: string}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'path' => $this->path];
    }
}
