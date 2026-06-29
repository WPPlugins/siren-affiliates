<?php

namespace Siren\Translations\Core\Services;

use Siren\Vendor\PHPNomad\Translations\Interfaces\TranslationStrategy;

class TranslationService
{
    protected TranslationStrategy $translationStrategy;

    public function __construct(TranslationStrategy $strategy)
    {
        $this->translationStrategy = $strategy;
    }

    /**
     * Translates a string, optionally with disambiguation context.
     *
     * @param string $text The source string to translate.
     * @param string|null $context Optional disambiguation context (e.g. 'noun' vs 'verb').
     * @return string The translated string, or the original if no translation exists.
     */
    public function translate(string $text, ?string $context = null): string
    {
        return $this->translationStrategy->translate($text, $context);
    }

    /**
     * Translates a plural string, optionally with disambiguation context.
     *
     * @param string $singular The singular form.
     * @param string $plural The plural form.
     * @param int $count The number used to determine which form to use.
     * @param string|null $context Optional disambiguation context.
     * @return string The translated string with the correct plural form.
     */
    public function translatePlural(string $singular, string $plural, int $count, ?string $context = null): string
    {
        return $this->translationStrategy->translatePlural($singular, $plural, $count, $context);
    }
}