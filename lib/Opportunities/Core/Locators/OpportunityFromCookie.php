<?php

namespace Siren\Opportunities\Core\Locators;

use DateTime;
use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;

class OpportunityFromCookie implements OpportunityLocator
{
    protected const COOKIE = 'oid';

    protected CookieSetterStrategy $cookieSetterStrategy;
    protected HttpRequestContext $request;

    public function __construct(CookieSetterStrategy $cookieSetterStrategy, HttpRequestContext $request)
    {
        $this->cookieSetterStrategy = $cookieSetterStrategy;
        $this->request = $request;
    }

    /**
     * @inheritDoc
     */
    public function getOpportunityId(): ?int
    {
        $cookie = $this->request->getCookie(static::COOKIE);

        if ($cookie !== null && is_numeric($cookie)) {
            return (int)$cookie;
        }

        return null;
    }

    /**
     * Sets the opportunity ID in a browser cookie with a 50-year expiration.
     *
     * @param int $opportunityId The opportunity ID to store in the cookie.
     * @return void
     */
    public function setOpportunityId(int $opportunityId): void
    {
        $date = new DateTime();
        $date->modify('+50 years');
        $this->cookieSetterStrategy->setCookie(
            static::COOKIE,
            $opportunityId,
            ['path' => '/', 'SameSite' => 'Strict', 'expires' => $date->format('U')]
        );
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'opportunity_from_cookie';
    }
}