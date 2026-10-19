<?php

namespace Siren\Extensions\Core\Interfaces;

use Siren\Extensions\Core\Enums\Features;

/**
 * More for one extension that a paid edition brings, such as store credit at
 * a WooCommerce checkout.
 *
 * An add-on is an initializer: it may bind classes, bind platform actions to
 * events, add listeners and load. It loads right after its extension, and
 * only when that extension is active. A paid edition registers its add-ons
 * through {@see \Siren\Extensions\Core\Events\ExtensionAddOnsRequested}, so
 * an edition without them ships and runs none of their code.
 */
interface ExtensionAddOn
{
    /**
     * The id of the extension this adds to, as {@see Extension::getId()} gives it.
     */
    public static function getExtensionId(): string;

    /**
     * The features this adds to the extension's own.
     *
     * @return Features::*[]
     */
    public function getSupports(): array;
}
