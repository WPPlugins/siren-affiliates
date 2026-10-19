<?php

namespace Siren\WordPress\Extensions\GravityForms\Services;

use GFAPI;
use RuntimeException;

/**
 * Where Gravity Forms keeps the Siren record ids a merchant picks: the
 * Siren sign-up feeds, active or not, and the forms whose product fields
 * name a collaborator.
 */
class GravityFormsSirenSettings
{
    public const ADDON_SLUG = 'siren-gravity-forms';

    /**
     * Every Siren feed on the site.
     *
     * @return array<int, array<string, mixed>> Feed id => feed meta.
     */
    public function feeds(): array
    {
        /** @phpstan-ignore class.notFound (Gravity Forms defines GFAPI at runtime) */
        $feeds = GFAPI::get_feeds(null, null, self::ADDON_SLUG, null);

        // Gravity Forms answers "not found" with an error when there are none.
        if (!is_array($feeds)) {
            return [];
        }

        $meta = [];
        foreach ($feeds as $feed) {
            $meta[(int) $feed['id']] = is_array($feed['meta'] ?? null) ? $feed['meta'] : [];
        }

        return $meta;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function saveFeed(int $feedId, array $meta): void
    {
        /** @phpstan-ignore class.notFound (Gravity Forms defines GFAPI at runtime) */
        $result = GFAPI::update_feed($feedId, $meta);

        if (is_wp_error($result)) {
            throw new RuntimeException(\esc_html($result->get_error_message()));
        }
    }

    /**
     * Every form, including inactive and trashed ones.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forms(): array
    {
        /** @phpstan-ignore class.notFound (Gravity Forms defines GFAPI at runtime) */
        return array_values(array_filter((array) GFAPI::get_forms(null, null), 'is_array'));
    }

    /**
     * @param array<string, mixed> $form
     */
    public function saveForm(array $form): void
    {
        /** @phpstan-ignore class.notFound (Gravity Forms defines GFAPI at runtime) */
        $result = GFAPI::update_form($form);

        if (is_wp_error($result)) {
            throw new RuntimeException(\esc_html($result->get_error_message()));
        }
    }
}
