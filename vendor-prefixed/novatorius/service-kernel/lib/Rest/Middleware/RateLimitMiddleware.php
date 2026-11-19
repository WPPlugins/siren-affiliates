<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Rest\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\Novatorius\Kernel\Rest\RateLimitsTable;

class RateLimitMiddleware implements Middleware
{
    protected DatabaseStrategy $db;
    protected RateLimitsTable $table;
    protected int $maxRequests;
    protected int $windowSeconds;

    public function __construct(DatabaseStrategy $db, RateLimitsTable $table)
    {
        $this->db = $db;
        $this->table = $table;
        $this->maxRequests = (int) ($_ENV['RATE_LIMIT_RPM'] ?? 120);
        $this->windowSeconds = 60;
    }

    public function process(Request $request): void
    {
        if ($this->maxRequests <= 0) {
            return;
        }

        $authHeader = $request->getHeader('authorization') ?? '';
        if (!empty($authHeader)) {
            $identifier = hash('sha256', $authHeader);
        } else {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            $identifier = hash('sha256', 'ip:' . $ip);
        }
        $now = time();
        $windowStart = $now - $this->windowSeconds;

        $this->ensureTable();
        $this->pruneExpired($windowStart);

        $count = $this->getRequestCount($identifier, $windowStart);

        if ($count >= $this->maxRequests) {
            throw new RestException('Rate limit exceeded. Try again later.', [], 429);
        }

        $this->recordRequest($identifier, $now);
    }

    protected function ensureTable(): void
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }

        $this->db->query(
            $this->db->parse(
                "CREATE TABLE IF NOT EXISTS ?n ("
                . "id INT AUTO_INCREMENT PRIMARY KEY, "
                . "identifier VARCHAR(64) NOT NULL, "
                . "request_time INT NOT NULL, "
                . "INDEX idx_identifier_time (identifier, request_time)"
                . ") ENGINE=InnoDB",
                $this->table->getName()
            )
        );
        $ensured = true;
    }

    protected function pruneExpired(int $windowStart): void
    {
        $query = $this->db->parse(
            "DELETE FROM ?n WHERE request_time < ?i",
            $this->table->getName(),
            $windowStart
        );
        $this->db->query($query);
    }

    protected function getRequestCount(string $identifier, int $windowStart): int
    {
        $query = $this->db->parse(
            "SELECT COUNT(*) as cnt FROM ?n WHERE identifier = ?s AND request_time >= ?i",
            $this->table->getName(),
            $identifier,
            $windowStart
        );
        $result = $this->db->query($query);

        if (is_array($result) && isset($result[0]['cnt'])) {
            return (int) $result[0]['cnt'];
        }

        return 0;
    }

    protected function recordRequest(string $identifier, int $time): void
    {
        $query = $this->db->parse(
            "INSERT INTO ?n (identifier, request_time) VALUES (?s, ?i)",
            $this->table->getName(),
            $identifier,
            $time
        );
        $this->db->query($query);
    }
}
