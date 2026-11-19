<?php

namespace Siren\OAuth\Core\Enums;

/**
 * The connector software an OAuth client says it is, by the RFC 7591
 * `software_id` it registers with.
 *
 * A connected site registers itself at `POST /oauth/register`. The WordPress
 * connector sends no `software_id`, so a client that names none is the
 * WordPress connector. A Medusa store's plugin registers as `siren-medusa`.
 *
 * Each value names the integration source Siren Cloud shows the site under on
 * a Property, and the name a person knows it by.
 *
 * @see \Siren\SaaS\Rest\OAuth\RegisterOAuthClient
 * @see \Siren\SaaS\Properties\PropertyIntegrationsDirectory
 */
enum ConnectorSoftware: string
{
    /** The WordPress connector. Also every client that registered with no `software_id`. */
    case WordPress = 'siren-wordpress';

    /** The Siren plugin for a Medusa store. */
    case Medusa = 'siren-medusa';

    /**
     * The connector a client's stored `software_id` names. A client with none,
     * or with a value not in this list, is the WordPress connector.
     * Registration refuses a value not in this list, so a stored one can only
     * be a value a later release removed. That is expected, so it logs
     * nothing.
     */
    public static function forClient(?string $softwareId): self
    {
        if ($softwareId === null) {
            return self::WordPress;
        }

        return self::tryFrom($softwareId) ?? self::WordPress;
    }

    /**
     * The source the connector shows under on a Property, as
     * {@see \Siren\Properties\Core\Interfaces\PropertyIntegrations} lists it:
     * `wordpress` or `medusa`.
     */
    public function integrationSource(): string
    {
        return match ($this) {
            self::WordPress => 'wordpress',
            self::Medusa => 'medusa',
        };
    }

    /** The name a person knows the connector's platform by: `WordPress` or `Medusa`. */
    public function integrationLabel(): string
    {
        return match ($this) {
            self::WordPress => 'WordPress',
            self::Medusa => 'Medusa',
        };
    }
}
