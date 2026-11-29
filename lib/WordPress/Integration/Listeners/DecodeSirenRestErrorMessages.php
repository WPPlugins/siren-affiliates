<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use Siren\WordPress\Core\Support\ThrownMessage;

/**
 * Sends the message of a Siren REST error as plain text.
 *
 * The WordPress zips escape every thrown exception message with esc_html()
 * where it is thrown, because WordPress.org reviews a throw as output (see
 * bin/build-lib/exception-message-escaper.php). That covers a message PHP
 * prints as HTML. But a REST error carries its message in JSON, and JSON is
 * not HTML: the admin app and every API caller read it as text, so an
 * apostrophe arrived as `&#039;` and the admin showed "The program&#039;s
 * collaborator group...".
 *
 * So the escaping is undone once, here, where a Siren route's error becomes
 * JSON: `error.message` in the error body Siren's routes send, and `message`
 * in the WordPress error a refused permission check sends. Each is decoded
 * from HTML entities to the text that was thrown. Nothing else in the
 * response changes, and no other plugin's route is touched.
 *
 * @implements CanHandle<Event>
 */
class DecodeSirenRestErrorMessages implements CanHandle
{
    public function __construct(protected HasRestNamespace $restNamespaceProvider)
    {
    }

    public function handle(Event $event): void
    {
        add_filter('rest_post_dispatch', [$this, 'decodeResponse'], 10, 3);
    }

    /**
     * WordPress's `rest_post_dispatch` filter.
     *
     * @param mixed $result The response WordPress is about to send.
     * @param mixed $server
     * @param mixed $request The request it answers.
     * @return mixed
     */
    public function decodeResponse($result, $server = null, $request = null)
    {
        if (!is_object($result) || !method_exists($result, 'get_data') || !method_exists($result, 'set_data')) {
            return $result;
        }

        if (!is_object($request) || !method_exists($request, 'get_route')) {
            return $result;
        }

        $namespace = '/' . trim($this->restNamespaceProvider->getRestNamespace(), '/');
        $route = (string) $request->get_route();

        if ($route !== $namespace && !str_starts_with($route, $namespace . '/')) {
            return $result;
        }

        $data = $result->get_data();

        if (is_array($data)) {
            $result->set_data(self::decodedErrorData($data));
        }

        return $result;
    }

    /**
     * The response data with an error's message decoded to plain text. Data
     * that holds no error comes back as it was.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function decodedErrorData(array $data): array
    {
        // The error body a Siren route sends: {"error": {"message": ...}}.
        if (isset($data['error']) && is_array($data['error']) && isset($data['error']['message']) && is_string($data['error']['message'])) {
            $data['error']['message'] = ThrownMessage::decode($data['error']['message']);
        }

        // A WordPress error, such as a refused permission check:
        // {"code": ..., "message": ..., "data": ...}.
        if (isset($data['code'], $data['message']) && is_string($data['message'])) {
            $data['message'] = ThrownMessage::decode($data['message']);
        }

        return $data;
    }
}
