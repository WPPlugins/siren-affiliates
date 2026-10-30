<?php

namespace Siren\Customers\Core\Models;

/**
 * One record in a shopper's export, such as one store identifier or one
 * sale, with its fields as label and value pairs.
 *
 * Items are grouped by the source that found them, so WordPress's export
 * tool and Cloud's download show the same sections.
 */
final class CustomerDataItem
{
    /**
     * @param string $groupId The section, such as `siren-sales`.
     * @param string $groupLabel The section's heading.
     * @param string $itemId The record's id inside its section, unique within the export.
     * @param array<string, string> $fields Label => value. Never a secret, token or key.
     */
    public function __construct(
        private string $groupId,
        private string $groupLabel,
        private string $itemId,
        private array $fields
    ) {
    }

    public function getGroupId(): string
    {
        return $this->groupId;
    }

    public function getGroupLabel(): string
    {
        return $this->groupLabel;
    }

    public function getItemId(): string
    {
        return $this->itemId;
    }

    /**
     * @return array<string, string>
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * @return array{groupId: string, groupLabel: string, itemId: string, fields: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'groupId' => $this->groupId,
            'groupLabel' => $this->groupLabel,
            'itemId' => $this->itemId,
            'fields' => $this->fields,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $fields = [];

        foreach (is_array($data['fields'] ?? null) ? $data['fields'] : [] as $label => $value) {
            if (is_scalar($value) || $value === null) {
                $fields[(string) $label] = (string) $value;
            }
        }

        return new self(
            (string) ($data['groupId'] ?? ''),
            (string) ($data['groupLabel'] ?? ''),
            (string) ($data['itemId'] ?? ''),
            $fields
        );
    }
}
