<?php

namespace Siren\EngineActivity\Core\Support;

use Siren\Core\Support\ShopperDataKeys;
use Siren\EngineActivity\Core\Models\PausedIngest;

/**
 * Keeps only what a paused event's replay needs, so shoppers' details never
 * wait in the queue.
 *
 * A replay reads the request's params, never its raw body: a webhook source
 * reads the parsed payload, and its signature was checked when it arrived.
 * So the raw body is never stored.
 *
 * A Stripe or Shopify delivery also carries the shopper's name, email,
 * phone, addresses and browser details, which no mapping reads. Those are
 * taken out of a webhook's params wherever they appear. A customer object,
 * whether under a `customer` key or a Stripe object of type `customer`,
 * keeps only its id, which a returning customer's sale and a renewal need.
 * Everything a mapping reads stays: amounts, currencies, line items and
 * their names, discount codes, tracking attributes, and ids.
 *
 * The sender's browser, referring page and address travel in request
 * headers, and a replay reads none of them, so {@see PERSONAL_HEADERS} are
 * dropped from every event, webhook or not.
 *
 * Applied when an event is queued, and once to events queued before this
 * rule existed ({@see \Siren\SaaS\Database\PausedIngestPersonalDataMigrator}).
 */
final class PausedRequestMinimizer
{
    /**
     * Keys whose values hold a shopper's details, at any depth of a webhook
     * payload. See {@see ShopperDataKeys}.
     *
     * @var list<string>
     */
    public const PERSONAL_KEYS = ShopperDataKeys::KEYS;

    /**
     * Request headers that say who or where the sender is: the browser, the
     * page they came from, and the address the request travelled from. No
     * replay reads them. A webhook's signature was checked when it arrived,
     * and its event type header stays.
     *
     * The list also holds x-siren-edge-auth, the secret Siren Cloud's edge
     * proxy sends to prove a request came through it. The web server removes
     * it before the app runs, and this keeps it out of storage if it ever
     * gets through.
     *
     * @var list<string>
     */
    public const PERSONAL_HEADERS = [
        'user-agent',
        'referer',
        'origin',
        'accept-language',
        'forwarded',
        'x-forwarded-for',
        'x-forwarded-host',
        'x-forwarded-proto',
        'x-forwarded-port',
        'x-real-ip',
        'x-client-ip',
        'x-original-forwarded-for',
        'true-client-ip',
        'cf-connecting-ip',
        'cf-ipcountry',
        'fastly-client-ip',
        'x-envoy-external-address',
        'via',
        'x-siren-edge-auth',
    ];

    /** Keys whose value is the shopper's customer record. Only its id is kept. */
    public const CUSTOMER_KEYS = ['customer'];

    /**
     * The request a paused event stores.
     *
     * @param string $kind One of the {@see PausedIngest} KIND_* values.
     * @param array{params?: mixed, headers?: mixed, body?: mixed} $request
     * @return array{params: array<string, mixed>, headers: array<string, mixed>, body: string}
     */
    public static function minimize(string $kind, array $request): array
    {
        $params = is_array($request['params'] ?? null) ? $request['params'] : [];

        if ($kind === PausedIngest::KIND_WEBHOOK) {
            $params = self::withoutPersonalData($params);
        }

        return [
            'params' => $params,
            'headers' => self::withoutPersonalHeaders(is_array($request['headers'] ?? null) ? $request['headers'] : []),
            'body' => '',
        ];
    }

    /**
     * The headers without the ones that name the sender's browser, page or
     * address. Also drops any `sec-ch-ua*` hint, which describes the browser.
     *
     * @param array<mixed> $headers
     * @return array<mixed>
     */
    public static function withoutPersonalHeaders(array $headers): array
    {
        $kept = [];

        foreach ($headers as $name => $value) {
            $lower = is_string($name) ? strtolower($name) : '';

            if (in_array($lower, self::PERSONAL_HEADERS, true) || str_starts_with($lower, 'sec-ch-ua')) {
                continue;
            }

            $kept[$name] = $value;
        }

        return $kept;
    }

    /**
     * Whether a stored request still holds more than {@see minimize()} keeps.
     *
     * @param array{params?: mixed, headers?: mixed, body?: mixed} $request
     */
    public static function needsMinimizing(string $kind, array $request): bool
    {
        return self::minimize($kind, $request) != [
            'params' => is_array($request['params'] ?? null) ? $request['params'] : [],
            'headers' => is_array($request['headers'] ?? null) ? $request['headers'] : [],
            'body' => is_string($request['body'] ?? null) ? $request['body'] : '',
        ];
    }

    /**
     * @param array<mixed> $values
     * @return array<mixed>
     */
    public static function withoutPersonalData(array $values): array
    {
        if (($values['object'] ?? null) === 'customer') {
            return array_intersect_key($values, ['id' => true, 'object' => true]);
        }

        $kept = [];

        foreach ($values as $key => $value) {
            $name = is_string($key) ? strtolower($key) : null;

            if (ShopperDataKeys::isShopperKey($key)) {
                continue;
            }

            if ($name !== null && in_array($name, self::CUSTOMER_KEYS, true) && is_array($value)) {
                $kept[$key] = array_key_exists('id', $value) ? ['id' => $value['id']] : [];
                continue;
            }

            $kept[$key] = is_array($value) ? self::withoutPersonalData($value) : $value;
        }

        return $kept;
    }
}
