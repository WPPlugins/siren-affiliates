<?php

namespace Siren\Users\Core\Models;

/**
 * Who a person proved to be by signing in through another account.
 *
 * Carries what is needed to sign them in, or to create their account in the
 * identity authority when it has none yet: the email address, the provider,
 * and the person's id and user name at that provider.
 *
 * @see \Siren\Users\Core\Interfaces\ExternalSignInProvider
 */
class ExternalIdentity
{
    /**
     * @param string $email The email address. On a verified sign-in it is the
     *                      address the identity authority holds for the account.
     * @param string $providerId The identity authority's id for the provider.
     * @param string $providerUserId The person's id at the provider.
     * @param string $providerUserName The person's user name at the provider.
     * @param string|null $authorityUserId The identity authority's id for the account, when one exists.
     * @param string $givenName Given name, when the provider shared one.
     * @param string $familyName Family name, when the provider shared one.
     */
    public function __construct(
        protected string $email,
        protected string $providerId,
        protected string $providerUserId,
        protected string $providerUserName,
        protected ?string $authorityUserId = null,
        protected string $givenName = '',
        protected string $familyName = ''
    ) {
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getProviderId(): string
    {
        return $this->providerId;
    }

    public function getProviderUserId(): string
    {
        return $this->providerUserId;
    }

    public function getProviderUserName(): string
    {
        return $this->providerUserName;
    }

    public function getAuthorityUserId(): ?string
    {
        return $this->authorityUserId;
    }

    public function getGivenName(): string
    {
        return $this->givenName;
    }

    public function getFamilyName(): string
    {
        return $this->familyName;
    }

    /**
     * The identity as plain values, for carrying it inside a signed token.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'email' => $this->email,
            'providerId' => $this->providerId,
            'providerUserId' => $this->providerUserId,
            'providerUserName' => $this->providerUserName,
            'givenName' => $this->givenName,
            'familyName' => $this->familyName,
        ];
    }

    /**
     * Rebuilds an identity from {@see toArray()} output.
     *
     * @param array<string, mixed> $data
     * @return self|null Null when the email or provider details are missing.
     */
    public static function fromArray(array $data): ?self
    {
        $text = fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';

        if ($text('email') === '' || $text('providerId') === '' || $text('providerUserId') === '') {
            return null;
        }

        return new self(
            $text('email'),
            $text('providerId'),
            $text('providerUserId'),
            $text('providerUserName'),
            null,
            $text('givenName'),
            $text('familyName')
        );
    }
}
