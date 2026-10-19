<?php

namespace Siren\Users\Core\Models;

/**
 * One way to sign in through another account, such as Google or GitHub, that
 * the identity authority offers.
 *
 * @see \Siren\Users\Core\Interfaces\ExternalSignInProvider::listProviders
 */
class ExternalSignInOption
{
    /**
     * @param string $id The identity authority's id for the provider.
     * @param string $slug A stable lowercase name the sign-in screen sends back, such as "google".
     * @param string $label The name a person recognizes, such as "Google".
     */
    public function __construct(
        protected string $id,
        protected string $slug,
        protected string $label
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getLabel(): string
    {
        return $this->label;
    }
}
