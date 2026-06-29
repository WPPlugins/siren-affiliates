<?php

namespace Siren\Translations\Core;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;

final class Initializer implements CanSetContainer, HasClassDefinitions
{
    use HasSettableContainer;

    /**
     * Returns class definitions for the translation domain.
     *
     * Note: As of phpnomad/translate v2.0, locale is an implementation concern
     * of the TranslationStrategy, so HasLanguage binding is no longer needed here.
     * The TranslationStrategy binding itself is handled by the platform initializer
     * (e.g., WordPressInitializer, SaaSInitializer, TestingInitializer).
     *
     * @return array
     */
    public function getClassDefinitions(): array
    {
        return [];
    }
}