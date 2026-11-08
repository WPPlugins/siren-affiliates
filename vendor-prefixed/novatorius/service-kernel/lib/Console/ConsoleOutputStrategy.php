<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Console;

use Siren\Vendor\PHPNomad\Console\Interfaces\OutputStrategy;

class ConsoleOutputStrategy implements OutputStrategy
{
    /** @inheritDoc */
    public function writeln(string $message): static
    {
        echo $message . PHP_EOL;
        return $this;
    }

    /** @inheritDoc */
    public function info(string $message): static
    {
        echo "\033[36m" . $message . "\033[0m" . PHP_EOL;
        return $this;
    }

    /** @inheritDoc */
    public function success(string $message): static
    {
        echo "\033[32m" . $message . "\033[0m" . PHP_EOL;
        return $this;
    }

    /** @inheritDoc */
    public function warning(string $message): static
    {
        echo "\033[33m" . $message . "\033[0m" . PHP_EOL;
        return $this;
    }

    /** @inheritDoc */
    public function error(string $message): static
    {
        echo "\033[31m" . $message . "\033[0m" . PHP_EOL;
        return $this;
    }

    /** @inheritDoc */
    public function newline(): static
    {
        echo PHP_EOL;
        return $this;
    }

    /** @inheritDoc */
    public function table(array $rows, array $headers = []): static
    {
        if (empty($rows)) {
            return $this;
        }

        if (empty($headers)) {
            $headers = array_keys($rows[0]);
        }

        // Normalize indexed rows to associative using headers
        $firstRow = reset($rows);
        if (array_keys($firstRow) === range(0, count($firstRow) - 1)) {
            $rows = array_map(function (array $row) use ($headers) {
                $assoc = [];
                foreach ($headers as $i => $header) {
                    $assoc[$header] = $row[$i] ?? '';
                }
                return $assoc;
            }, $rows);
        }

        $widths = [];
        foreach ($headers as $header) {
            $widths[$header] = mb_strlen($header);
        }

        foreach ($rows as $row) {
            foreach ($headers as $header) {
                $value = (string) ($row[$header] ?? '');
                $widths[$header] = max($widths[$header], mb_strlen($value));
            }
        }

        $parts = [];
        foreach ($headers as $header) {
            $parts[] = str_repeat('-', $widths[$header] + 2);
        }
        $separator = '+' . implode('+', $parts) . '+';

        echo $separator . PHP_EOL;
        $headerCells = [];
        foreach ($headers as $header) {
            $headerCells[] = ' ' . str_pad($header, $widths[$header]) . ' ';
        }
        echo '|' . implode('|', $headerCells) . '|' . PHP_EOL;
        echo $separator . PHP_EOL;

        foreach ($rows as $row) {
            $cells = [];
            foreach ($headers as $header) {
                $value = (string) ($row[$header] ?? '');
                $cells[] = ' ' . str_pad($value, $widths[$header]) . ' ';
            }
            echo '|' . implode('|', $cells) . '|' . PHP_EOL;
        }

        echo $separator . PHP_EOL;

        return $this;
    }
}
