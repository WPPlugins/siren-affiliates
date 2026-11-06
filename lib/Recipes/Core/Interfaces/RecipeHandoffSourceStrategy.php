<?php

namespace Siren\Recipes\Core\Interfaces;

/** Reads one immutable recipe and its setup context from the handoff source. */
interface RecipeHandoffSourceStrategy
{
    /**
     * @return array{recipeId: string, payload: array<string, mixed>, setupContext: array{platform?: string}}
     * @throws \Siren\Recipes\Core\Exceptions\RecipeFetchException When the record is missing, expired or malformed.
     * @throws \RuntimeException When the source cannot answer yet.
     */
    public function fetch(string $recipeId): array;
}
