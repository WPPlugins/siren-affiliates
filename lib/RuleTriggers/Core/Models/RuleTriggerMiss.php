<?php

namespace Siren\RuleTriggers\Core\Models;

/**
 * Why a happening didn't fit a rule's settings, as the declarer of those
 * settings says it, for a consumer that tells its manager why it did
 * nothing.
 *
 * - {@see self::NOT_MET}: the happening was read and a setting didn't hold,
 *   such as an application that failed a test on its answers.
 * - {@see self::NO_LONGER_FITS}: a setting can't be read any more, such as a
 *   test on a question its form no longer has. The consumer acts on nothing
 *   until the rule is fixed.
 *
 * `$reason` is a clause in the merchant's words, with no capital letter
 * forced and no closing stop, that names the setting the happening missed.
 * It never holds an id or anything personal from the happening, since a
 * consumer may store it in a log, such as "Followers didn't pass the test
 * (more than 10000)". A consumer ends the sentence in its own words.
 */
final class RuleTriggerMiss
{
    public const NOT_MET = 'not_met';
    public const NO_LONGER_FITS = 'no_longer_fits';

    /**
     * @param string $kind One of the constants.
     * @param string $reason What didn't fit, as a clause.
     * @param string $key The setting that didn't fit.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $reason,
        public readonly string $key
    ) {
        if (!in_array($kind, [self::NOT_MET, self::NO_LONGER_FITS], true)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a programming error for the log or a JSON error response; never echoed as HTML.
            throw new \InvalidArgumentException(\esc_html(sprintf('"%s" is not a kind of miss.', $kind)));
        }
    }
}
