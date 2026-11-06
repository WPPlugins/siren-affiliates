<?php

namespace Siren\Recipes\Core\Models;

/**
 * How one recipe apply should run, beside the recipe itself.
 *
 * The recipe schema refuses unknown top-level keys, so these ride in their
 * own request parameters, which the apply and preview routes take off the
 * request before the recipe is read.
 *
 * - `configurationOnly` brings in configuration and leaves out the people a
 *   recipe carries: its collaborators (with their coupons, aliases and
 *   bindings), the members of its collaborator groups, and its mappings,
 *   which tie a record to one store's ids. Many catalog recipes ship sample
 *   collaborators at example.com, and an org should never receive them.
 * - `paused` creates every program and distributor inactive, so nothing
 *   credits until the org switches them on.
 * - `importKey` names this import. A named import runs once per org, so a
 *   refresh, a retry or a second tab cannot apply it twice. An apply with no
 *   key runs every time, as it always has.
 * - `source` says where the recipe came from, such as a CSV file and how its
 *   columns were mapped to collaborator fields. It is kept with the import,
 *   so the next import of a file like it can start from the same mapping.
 *
 * @see \Siren\Recipes\Service\Services\RecipeImportRequestReader
 */
final class RecipeImportOptions
{
    public const CONFIGURATION_ONLY_PARAM = 'configurationOnly';
    public const PAUSED_PARAM = 'paused';
    public const IMPORT_KEY_PARAM = 'importKey';
    public const SOURCE_PARAM = 'source';

    /** Every request parameter that is an option rather than part of the recipe. */
    public const PARAMS = [
        self::CONFIGURATION_ONLY_PARAM,
        self::PAUSED_PARAM,
        self::IMPORT_KEY_PARAM,
        self::SOURCE_PARAM,
    ];

    /** The longest import key kept. A longer one is cut, never refused. */
    public const MAX_IMPORT_KEY_LENGTH = 191;

    /** The most mapped columns a source keeps. */
    public const MAX_SOURCE_COLUMNS = 200;

    /**
     * @param array{kind: string, fileName: string|null, mapping: array<string, string>}|null $source
     */
    public function __construct(
        public readonly bool $configurationOnly = false,
        public readonly bool $paused = false,
        public readonly ?string $importKey = null,
        public readonly ?array $source = null
    ) {
    }

    /**
     * The source a request names, kept to plain text of bounded size, or
     * null when it names none.
     *
     * @return array{kind: string, fileName: string|null, mapping: array<string, string>}|null
     */
    public static function sourceFrom(mixed $value): ?array
    {
        if (!is_array($value) || !is_string($value['kind'] ?? null) || trim($value['kind']) === '') {
            return null;
        }

        $mapping = [];

        foreach (is_array($value['mapping'] ?? null) ? $value['mapping'] : [] as $column => $field) {
            if (count($mapping) >= self::MAX_SOURCE_COLUMNS) {
                break;
            }

            if (is_string($field)) {
                $mapping[mb_substr((string) $column, 0, 255)] = mb_substr($field, 0, 100);
            }
        }

        $fileName = is_string($value['fileName'] ?? null) ? mb_substr(trim($value['fileName']), 0, 255) : null;

        return [
            'kind' => mb_substr(trim($value['kind']), 0, 32),
            'fileName' => $fileName === '' ? null : $fileName,
            'mapping' => $mapping,
        ];
    }

    /**
     * @return array{configurationOnly: bool, paused: bool, importKey: string|null, source: array{kind: string, fileName: string|null, mapping: array<string, string>}|null}
     */
    public function toArray(): array
    {
        return [
            self::CONFIGURATION_ONLY_PARAM => $this->configurationOnly,
            self::PAUSED_PARAM => $this->paused,
            self::IMPORT_KEY_PARAM => $this->importKey,
            self::SOURCE_PARAM => $this->source,
        ];
    }
}
