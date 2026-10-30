<?php

namespace Siren\Opportunities\Core\Locators;

use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;
use Siren\Opportunities\Core\Services\OpportunityTrackingTokenService;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Finds the opportunity a request names in a header.
 *
 * - `X-Siren-Token` holds a signed tracking token, which counts only when
 *   this platform signed it ({@see OpportunityTrackingTokenService}). A
 *   connected site sends the token Siren Cloud gave its shopper this way.
 *   WordPress signs nothing, so it never reads this header.
 * - `X-Siren-Oid` holds a bare opportunity id.
 */
class OpportunityFromHeader implements OpportunityLocator
{
    protected const HEADER = 'X-Siren-Oid';
    protected const TOKEN_HEADER = 'X-Siren-Token';

    protected HttpRequestContext $request;
    protected ?OpportunityTrackingTokenService $tokens;

    public function __construct(HttpRequestContext $request, ?OpportunityTrackingTokenService $tokens = null, protected ?TestSaleContext $testSales = null)
    {
        $this->request = $request;
        $this->tokens = $tokens;
    }

    /**
     * @inheritDoc
     */
    public function getOpportunityId(): ?int
    {
        // A test sale's request is an admin's, not the visitor's.
        if ($this->testSales?->isActive()) {
            return null;
        }

        if ($this->tokens !== null) {
            $signed = $this->tokens->verify($this->request->getHeader(static::TOKEN_HEADER));

            if ($signed !== null) {
                return $signed;
            }
        }

        $header = $this->request->getHeader(static::HEADER);

        if ($header !== null && is_numeric($header)) {
            return (int)$header;
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'opportunity_from_header';
    }
}
