<?php

namespace Siren\WordPress\Integration\Utilities;

/**
 * Converts color values between formats for Global Styles integration.
 *
 * Used to convert WordPress Global Styles hex colors into the HSL format
 * expected by the collaborator portal's CSS variables.
 *
 * @see \Siren\WordPress\Integration\Listeners\SetupCollaboratorPortal
 */
class ColorConverter
{
    /**
     * Convert a hex color to space-separated HSL values.
     *
     * Returns format like "164 84% 27%" matching the CSS custom property
     * format used in the portal's index.css (e.g., `--primary: 164 84% 27%`).
     *
     * @param string $hex Hex color string with or without leading #
     * @return string Space-separated HSL string (e.g., "164 84% 27%")
     */
    /**
     * Derive a light tint from a hex color for hover backgrounds.
     *
     * Preserves the hue and saturation but sets lightness to 95%.
     *
     * @param string $hex Hex color string
     * @return string Space-separated HSL string (e.g., "164 84% 95%")
     */
    public static function hexToAccentTint(string $hex): string
    {
        $hsl = self::hexToHsl($hex);
        // Replace the lightness value (last percentage) with 95%
        return preg_replace('/[\d.]+%$/', '95%', $hsl);
    }

    /**
     * Derive a dark shade from a hex color for hover text.
     *
     * Preserves the hue and saturation but sets lightness to 25%.
     *
     * @param string $hex Hex color string
     * @return string Space-separated HSL string (e.g., "164 84% 25%")
     */
    public static function hexToAccentShade(string $hex): string
    {
        $hsl = self::hexToHsl($hex);
        return preg_replace('/[\d.]+%$/', '25%', $hsl);
    }

    public static function hexToHsl(string $hex): string
    {
        $hex = ltrim($hex, '#');

        // Handle shorthand hex (e.g., "fff" -> "ffffff")
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;

        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;

        // Lightness
        $l = ($max + $min) / 2;

        if ($delta == 0) {
            // Achromatic (gray)
            return "0 0% " . round($l * 100) . "%";
        }

        // Saturation
        $s = $delta / (1 - abs(2 * $l - 1));

        // Hue
        if ($max === $r) {
            $h = 60 * fmod(($g - $b) / $delta, 6);
        } elseif ($max === $g) {
            $h = 60 * (($b - $r) / $delta + 2);
        } else {
            $h = 60 * (($r - $g) / $delta + 4);
        }

        if ($h < 0) {
            $h += 360;
        }

        return round($h, 1) . " " . round($s * 100, 1) . "% " . round($l * 100, 1) . "%";
    }
}
