<?php

namespace Siren\Core\Service\Interceptors;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

/**
 * Sanitizes JSON responses so they survive frontend schema validation.
 *
 * Resolvers and adapters return native PHP values; this interceptor walks the
 * response payload and fixes the two things that consistently break Zod:
 *
 * 1. DateTimeInterface → ISO 8601 string. Without this, json_encode emits
 *    {"date":"...","timezone_type":3,"timezone":"..."} — an object, not a
 *    string. Frontend schemas expecting a date string reject the response.
 *
 * 2. Numeric-keyed-but-not-sequential arrays → sequential lists. PHP's
 *    array_map / array_filter preserve keys, so a result indexed by primary
 *    key (e.g., [5 => ..., 7 => ...]) JSON-encodes as {"5":...,"7":...} —
 *    an object, not an array. Re-keying with array_values restores the list.
 *
 * Registered globally via {@see \Siren\Core\Service\RestInitializer}, so it
 * runs on every REST endpoint without per-controller opt-in.
 */
class ResponseNormalizerInterceptor implements Interceptor
{
    public function process(Request $request, Response $response): void
    {
        $data = $response->getJson();

        // A response with no body (e.g. 204 No Content after a permanent
        // delete) must stay body-less. Both Response implementations route a
        // null JSON payload through Arr::wrap(), which yields [null] rather
        // than []. Calling setJson() on that would populate Content-Type and
        // write "[null]" into the body, which HTTP clients reject as
        // "data after Connection: close".
        if (empty($data) || $data === [null]) {
            return;
        }

        $response->setJson($this->normalize($data));
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function normalize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if (!is_array($value) || $value === []) {
            return $value;
        }

        $value = Arr::map($value, fn($child) => $this->normalize($child));

        // Arr::isAssociative returns false when every key is an int. In that
        // case we always re-index — array_values is a no-op on a sequential
        // array, but rescues id-keyed arrays that would otherwise JSON-encode
        // as objects.
        return Arr::isAssociative($value) ? $value : Arr::values($value);
    }
}
