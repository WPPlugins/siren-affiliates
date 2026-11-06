<?php

namespace Siren\Http\Core\Interfaces;

use Siren\Http\Core\Exceptions\UnsafeUrlException;
use Siren\Http\Core\Models\OutboundPage;

/**
 * Reads a public web page at a URL a customer gave, under the outbound rules.
 *
 * For a check that needs to see the page, such as reading which store a
 * storefront belongs to. Each redirect is checked again before it is
 * followed, and only a capped part of the page is kept.
 */
interface OutboundPageReader
{
    /**
     * @param string $url The customer's URL.
     * @return OutboundPage The page, or the transport error.
     * @throws UnsafeUrlException When the URL, a redirect, or an address either resolves to is not allowed. Nothing more is fetched.
     */
    public function read(string $url): OutboundPage;
}
