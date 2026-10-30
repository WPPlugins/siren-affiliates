<?php

namespace Siren\Opportunities\Core\Locators;

use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Reads and writes the visitor's opportunity cookie, `oid`.
 */
class OpportunityFromCookie implements OpportunityLocator
{
    protected const COOKIE = 'oid';

    /**
     * How long the cookie lasts, in days. Browsers cap a cookie's lifetime at
     * 400 days, so this matches the longest the visit token of the website
     * tracking script lasts ({@see \Siren\Inbound\Service\Services\StorefrontAttributionWindow}).
     * Each program's own expiration still decides how long a referral earns.
     */
    public const LIFETIME_DAYS = 400;

    protected CookieSetterStrategy $cookieSetterStrategy;
    protected HttpRequestContext $request;

    /**
     * @param TestSaleContext|null $testSales Whether a test sale is being recorded. The container always supplies it.
     */
    public function __construct(CookieSetterStrategy $cookieSetterStrategy, HttpRequestContext $request, protected ?TestSaleContext $testSales = null)
    {
        $this->cookieSetterStrategy = $cookieSetterStrategy;
        $this->request = $request;
    }

    /**
     * @inheritDoc
     */
    public function getOpportunityId(): ?int
    {
        // A test sale is sent from an admin's browser, which is not the
        // visitor. Its visit opens an opportunity of its own. The cookie is
        // still written, since the visit reads its opportunity back from it.
        if ($this->testSales?->isActive()) {
            return null;
        }

        $cookie = $this->request->getCookie(static::COOKIE);

        if ($cookie !== null && is_numeric($cookie)) {
            return (int)$cookie;
        }

        return null;
    }

    /**
     * Sets the opportunity ID in a browser cookie that lasts
     * {@see self::LIFETIME_DAYS} days.
     *
     * @param int $opportunityId The opportunity ID to store in the cookie.
     * @return void
     */
    public function setOpportunityId(int $opportunityId): void
    {
        $this->cookieSetterStrategy->setCookie(
            static::COOKIE,
            (string) $opportunityId,
            ['path' => '/', 'SameSite' => 'Strict', 'expires' => time() + self::LIFETIME_DAYS * 86400]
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