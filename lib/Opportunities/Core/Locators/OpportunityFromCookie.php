<?php

namespace Siren\Opportunities\Core\Locators;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy;
use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Reads and writes the visitor's opportunity cookie, `oid`.
 *
 * A cookie set in this request reaches the browser only with the response,
 * so it is remembered and read ahead of the one the browser sent. Without
 * that, a second lookup in the same request, such as a referred visit's
 * landing page crediting its author, would open a second opportunity. The
 * remembered id stands only while the request, its address and the
 * browser's cookie are still the ones it was set in. A worker that replays
 * one queued visit after another sets each replay's request, so it never
 * carries one visitor's opportunity into the next.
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

    /** The id set in this request, ahead of the browser's cookie. */
    protected ?int $setThisRequest = null;

    /** The browser's cookie when the id was set. */
    protected ?string $replacedCookie = null;

    /** The current request when the id was set. */
    protected ?Request $setIn = null;

    /** The request's address when the id was set. */
    protected ?string $setAt = null;

    /**
     * @param TestSaleContext|null $testSales Whether a test sale is being recorded. The container always supplies it.
     * @param CurrentRequestStrategy|null $requests The request being handled. The container always supplies it.
     */
    public function __construct(
        CookieSetterStrategy $cookieSetterStrategy,
        HttpRequestContext $request,
        protected ?TestSaleContext $testSales = null,
        protected ?CurrentRequestStrategy $requests = null
    )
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

        if ($this->setThisRequest !== null && $this->isSameRequest($cookie)) {
            return $this->setThisRequest;
        }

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
        $this->replacedCookie = $this->request->getCookie(static::COOKIE);
        $this->setIn = $this->requests?->getCurrentRequest();
        $this->setAt = $this->request->getRequestUri();
        $this->setThisRequest = $opportunityId;

        $this->cookieSetterStrategy->setCookie(
            static::COOKIE,
            (string) $opportunityId,
            ['path' => '/', 'SameSite' => 'Strict', 'expires' => time() + self::LIFETIME_DAYS * 86400]
        );
    }

    /**
     * Forgets the id set in this request, as a new request starts.
     */
    public function forget(): void
    {
        $this->setThisRequest = null;
        $this->replacedCookie = null;
        $this->setIn = null;
        $this->setAt = null;
    }

    /**
     * Whether this is still the request the id was set in.
     */
    protected function isSameRequest(?string $cookie): bool
    {
        return $cookie === $this->replacedCookie
            && $this->requests?->getCurrentRequest() === $this->setIn
            && $this->request->getRequestUri() === $this->setAt;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'opportunity_from_cookie';
    }
}