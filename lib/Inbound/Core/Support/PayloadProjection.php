<?php

namespace Siren\Inbound\Core\Support;

/**
 * Keeps only the parts of a webhook body that given paths read.
 *
 * A refund that arrives before its order is kept until the order is
 * recorded. The refund's body carries more than the refund rules read, such
 * as the shopper's name, email and billing address on a Stripe charge. So
 * only what the paths read is kept: the same keys, list positions and filter
 * fields, so that {@see JsonPathReader} reads the same values from the kept
 * copy as from the whole body, and nothing else.
 *
 * - {@see keep()} keeps one path: every key on the way, and the value at the
 *   end. A filter step keeps the one entry the reader would pick, at the same
 *   position, with the field it was picked by.
 * - {@see keepEach()} keeps a list, each entry cut down by a callback, for
 *   paths read from every entry of a list, such as a sum of line amounts.
 */
final class PayloadProjection
{
    public function __construct(private JsonPathReader $reader)
    {
    }

    /**
     * Adds to $kept the part of $data that reading $path touches.
     *
     * @param array<mixed> $data The whole body, or one entry of a list in it.
     * @param array<mixed> $kept What is kept so far.
     * @return array<mixed>
     */
    public function keep(array $data, string $path, array $kept = []): array
    {
        $steps = $this->reader->steps($path);

        if ($steps === null) {
            return $kept;
        }

        $result = $this->copy($data, $steps, 0, $kept, null);

        return is_array($result) ? $result : $kept;
    }

    /**
     * Adds to $kept the list at $listPath, each entry cut down by $entry.
     * Entries that are not objects are dropped, as every reader of a list
     * skips them.
     *
     * @param array<mixed> $data
     * @param callable(array<mixed>): array<mixed> $entry Keeps what is read from one entry.
     * @param array<mixed> $kept
     * @return array<mixed>
     */
    public function keepEach(array $data, string $listPath, callable $entry, array $kept = []): array
    {
        $steps = $this->reader->steps($listPath);

        if ($steps === null) {
            return $kept;
        }

        $leaf = static function (mixed $list) use ($entry): ?array {
            if (!is_array($list)) {
                return null;
            }

            $out = [];

            foreach ($list as $index => $item) {
                if (is_array($item)) {
                    $out[$index] = $entry($item);
                }
            }

            return $out;
        };

        $result = $this->copy($data, $steps, 0, $kept, $leaf);

        return is_array($result) ? $result : $kept;
    }

    /**
     * Puts list entries back in their order, so a filter on the kept copy
     * picks the entry it picked on the whole body.
     *
     * @param array<mixed> $kept
     * @return array<mixed>
     */
    public function finish(array $kept): array
    {
        $isList = $kept !== [] && array_reduce(array_keys($kept), fn(bool $all, $key) => $all && is_int($key), true);

        if ($isList) {
            ksort($kept);
        }

        foreach ($kept as $key => $value) {
            if (is_array($value)) {
                $kept[$key] = $this->finish($value);
            }
        }

        return $kept;
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $steps
     * @param (callable(mixed): ?array<mixed>)|null $leaf Cuts down the value at the end of the path.
     */
    private function copy(mixed $source, array $steps, int $index, mixed $target, ?callable $leaf): mixed
    {
        if ($index === count($steps)) {
            $value = $leaf === null ? $source : $leaf($source);

            if ($value === null && $leaf !== null) {
                return $target;
            }

            return is_array($value) && is_array($target) ? array_replace_recursive($target, $value) : $value;
        }

        if (!is_array($source)) {
            return $target;
        }

        $target = is_array($target) ? $target : [];
        [$kind, $name, $equals] = $steps[$index];

        if ($kind === 'key') {
            if (!array_key_exists($name, $source)) {
                return $target;
            }

            $target[$name] = $this->copy($source[$name], $steps, $index + 1, $target[$name] ?? null, $leaf);

            return $target;
        }

        // The first entry whose field equals the value, as the reader picks it.
        foreach ($source as $position => $entry) {
            if (!is_array($entry) || !array_key_exists($name, $entry)) {
                continue;
            }

            $candidate = $entry[$name];

            if (is_bool($candidate) || !is_scalar($candidate) || (string) $candidate !== $equals) {
                continue;
            }

            $kept = is_array($target[$position] ?? null) ? $target[$position] : [];
            $kept[$name] = $candidate;
            $target[$position] = $this->copy($entry, $steps, $index + 1, $kept, $leaf);

            return $target;
        }

        return $target;
    }
}
