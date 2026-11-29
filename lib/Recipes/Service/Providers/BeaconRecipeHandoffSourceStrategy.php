<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Core\Interfaces\RecipeHandoffSourceStrategy;
use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;

/** New captures read Beacon directly. Accepted tenant jobs own later recovery. */
final class BeaconRecipeHandoffSourceStrategy implements RecipeHandoffSourceStrategy
{
    public function __construct(protected FetchStrategy $fetch, protected RecipeSourceConfigProvider $config)
    {
    }

    public function fetch(string $recipeId): array
    {
        try {
            $response = $this->fetch->fetch(new FetchPayload(
                rtrim($this->config->getBeaconBaseUrl(), '/') . '/recipes/' . rawurlencode($recipeId) . '/handoff',
                null, 'GET', ['Accept' => 'application/json']
            ));
        } catch (\Exception $error) {
            throw new \RuntimeException('The saved recipe could not be read from Beacon.', 0, $error); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
        if (in_array($response->getStatus(), [404, 410], true)) {
            throw new RecipeFetchException('The saved recipe has expired or is unavailable.');
        }
        if ($response->getStatus() !== 200) {
            throw new \RuntimeException('The saved recipe could not be read from Beacon.');
        }
        try {
            $body = $response->getBody();
            if (strlen($body) > 132096) throw new RecipeFetchException('The saved recipe is too large.');
            $object = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
            if (!$object instanceof \stdClass || !(($object->payload ?? null) instanceof \stdClass)
                || !(($object->setupContext ?? null) instanceof \stdClass)) {
                throw new RecipeFetchException('Beacon returned an invalid recipe handoff.');
            }
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $context = $data['setupContext'];
            if (!is_string($data['recipeId'] ?? null) || array_diff(array_keys($context), ['platform']) !== []
                || strlen((string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > 128
                || (array_key_exists('platform', $context) && !is_string($context['platform']))) {
                throw new RecipeFetchException('Beacon returned an invalid recipe handoff.');
            }
            return ['recipeId' => $data['recipeId'], 'payload' => $data['payload'],
                'setupContext' => in_array($context['platform'] ?? null, ['shopify', 'stripe', 'wordpress', 'api'], true)
                    ? ['platform' => $context['platform']] : []];
        } catch (\JsonException $error) {
            throw new RecipeFetchException('The saved recipe could not be read from Beacon.', 0, $error); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }
}
