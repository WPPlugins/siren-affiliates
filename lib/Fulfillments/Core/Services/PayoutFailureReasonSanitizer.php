<?php

namespace Siren\Fulfillments\Core\Services;

/**
 * Turns whatever a payout method threw into text that is safe to keep on the
 * payout and to write to a log.
 *
 * A provider's message is the only thing that tells an admin a bad API key
 * from insufficient funds, so the message is kept. Providers also echo the
 * credential they were given, usually masked ("sk_live_****abcd") and now and
 * then in full, and a failed HTTP call can carry a bearer token or a signed
 * URL in its text. So anything shaped like a credential is cut down to its
 * prefix and last four characters before the text goes anywhere. A value the
 * provider already masked is left as it came.
 *
 * The result is one line, at most {@see self::MAX_LENGTH} characters, which is
 * the width of the column that stores it.
 *
 * @see \Siren\Fulfillments\Service\Services\AutofulfillmentService::process()
 * @see \Siren\Fulfillments\Database\Service\Datastores\Payout\PayoutsTable
 */
class PayoutFailureReasonSanitizer
{
    public const MAX_LENGTH = 500;

    /**
     * Used when a failure carried no message at all, so the admin still sees
     * that the attempt was made and failed.
     */
    public const FALLBACK = 'The payout method failed and gave no reason.';

    /** How many trailing characters of a credential stay readable. */
    protected const VISIBLE_TAIL = 4;

    public function sanitize(string $message): string
    {
        // One line, no control characters.
        $message = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $message);
        $message = trim((string) preg_replace('/\s+/u', ' ', $message));

        if ($message === '') {
            return self::FALLBACK;
        }

        // Credentials inside a URL: https://user:password@host
        $message = (string) preg_replace('#(://)[^/\s:@]+:[^/\s@]+@#', '$1****:****@', $message);

        // Provider keys with a known prefix: Stripe secret, restricted and
        // publishable keys, and Stripe webhook signing secrets.
        $message = $this->maskAfterPrefix($message, '(?:sk|rk|pk)_(?:live|test)_|whsec_');

        // Authorization header values. Sixteen characters or more, so that
        // ordinary words after "Bearer" or "Basic" are left alone.
        $message = $this->maskAfterPrefix($message, '(?:Bearer|Basic)\s+', 16);

        // key=value and "key": "value" pairs whose key names a credential.
        $message = $this->maskAfterPrefix(
            $message,
            '(?:api[_-]?key|client[_-]?secret|secret|password|passwd|access[_-]?token|refresh[_-]?token|token|signature)["\']?\s*[:=]\s*["\']?'
        );

        // Any other long unbroken run of key-like characters that mixes
        // letters and digits. PayPal client secrets and access tokens have no
        // prefix to match on, so length and shape are all there is to go by.
        $message = (string) preg_replace_callback(
            '/(?<![A-Za-z0-9_\-])[A-Za-z0-9_\-]{32,}(?![A-Za-z0-9_\-])/',
            function (array $match): string {
                $token = $match[0];

                if (!preg_match('/[A-Za-z]/', $token) || !preg_match('/[0-9]/', $token)) {
                    return $token;
                }

                return substr($token, 0, self::VISIBLE_TAIL) . '****' . substr($token, -self::VISIBLE_TAIL);
            },
            $message
        );

        if (mb_strlen($message) > self::MAX_LENGTH) {
            $message = mb_substr($message, 0, self::MAX_LENGTH - 3) . '...';
        }

        return $message;
    }

    /**
     * Masks the credential that follows a prefix, keeping the prefix and the
     * credential's last four characters. A credential shorter than eight
     * characters is masked whole, because its tail would be most of it.
     */
    protected function maskAfterPrefix(string $message, string $prefixPattern, int $minLength = 6): string
    {
        return (string) preg_replace_callback(
            '/(' . $prefixPattern . ')([A-Za-z0-9_\-\.\/+=~]{' . $minLength . ',})/i',
            function (array $match): string {
                $secret = $match[2];
                $tail = strlen($secret) >= 8 ? substr($secret, -self::VISIBLE_TAIL) : '';

                return $match[1] . '****' . $tail;
            },
            $message
        );
    }
}
