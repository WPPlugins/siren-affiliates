<?php

namespace Siren\Core\Support;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

/**
 * Says whether a request carried a top-level parameter, a null value
 * included.
 *
 * A save that sends `"collaboratorGroupId": null` means "clear it", which is
 * not the same as leaving the key out. Siren Cloud's request answers
 * hasParam() true for that key. PHPNomad's WordPress request answers false,
 * because it asks isset(), which is false for a null value. So on WordPress a
 * listener that asks hasParam() alone never sees the clear. This reads the
 * request's parameters, where WordPress keeps the null under its key.
 */
final class SentParam
{
    public static function in(Request $request, string $name): bool
    {
        return $request->hasParam($name) || array_key_exists($name, $request->getParams());
    }

    /**
     * Whether the request carried the parameter with a value other than
     * null. A route that reads a null as "left out" asks this, and then
     * answers the same on both platforms.
     */
    public static function withValue(Request $request, string $name): bool
    {
        return self::in($request, $name) && $request->getParam($name) !== null;
    }
}
