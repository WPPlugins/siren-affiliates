<?php

namespace Siren\Validations\Core\Interfaces;

/**
 * The page a visitor sees after following a link that carries an action
 * token, such as "approve this collaborator" in an email.
 *
 * Showing that page means writing a status line and headers, rendering a
 * template and ending the request, all of which belong to the platform. The
 * token listener is shared code, so it asks for the page through this
 * interface and never calls the platform itself.
 *
 * A platform with no such page says so with canRespond(), and the listener
 * then leaves the token alone. The hosted app is one: its links open its own
 * screens, and a `siren-token` parameter on a request means nothing there.
 */
interface TokenResultPage
{
    /**
     * Whether this platform shows a page for an action token.
     */
    public function canRespond(): bool;

    /**
     * Shows the result of the token's action and ends the request.
     *
     * @param int $status The HTTP status the action resolved to.
     * @param array<string, mixed> $payload The decoded token, empty when it could not be read.
     */
    public function respond(int $status, array $payload): void;
}
