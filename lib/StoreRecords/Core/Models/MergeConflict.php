<?php

namespace Siren\StoreRecords\Core\Models;

/**
 * A question the merchant must answer before a merge runs, such as "Who
 * should SAVE20 credit?" when the coupons are linked to different
 * collaborators.
 *
 * The key names the question, the options are the answers the merchant may
 * pick, and `multiple` says whether they may pick more than one, as a
 * customer may keep several collaborator links.
 */
final class MergeConflict
{
    /**
     * @param string $key The question, such as `holderId`.
     * @param list<int|string> $options The answers to choose from, such as collaborator ids.
     * @param bool $multiple Whether more than one answer may be picked.
     */
    public function __construct(
        public readonly string $key,
        public readonly array $options,
        public readonly bool $multiple = false
    ) {
    }

    /**
     * Whether an answer is one this question accepts.
     *
     * @param mixed $answer
     */
    public function accepts($answer): bool
    {
        $picked = $this->multiple && is_array($answer) ? $answer : [$answer];

        if ($picked === [] || (!$this->multiple && is_array($answer))) {
            return false;
        }

        $allowed = array_map('strval', $this->options);

        foreach ($picked as $value) {
            if (!is_scalar($value) || !in_array((string) $value, $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{key: string, options: list<int|string>, multiple: bool}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'options' => $this->options, 'multiple' => $this->multiple];
    }
}
