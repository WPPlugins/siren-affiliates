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
 * - `variableAnswers` says which existing record each of the recipe's
 *   variables ties to, as `{ "<variable identifier>": <record id> }`. The
 *   recipe itself is never rewritten with them.
 *
 * @see \Siren\Recipes\Service\Services\RecipeImportRequestReader
 */
final class RecipeImportOptions
{
    public const CONFIGURATION_ONLY_PARAM = 'configurationOnly';
    public const PAUSED_PARAM = 'paused';
    public const IMPORT_KEY_PARAM = 'importKey';
    public const SOURCE_PARAM = 'source';
    /** Which existing record each recipe variable ties to. Its name differs from the recipe's own `variables` stanza, which stays in the recipe. */
    public const VARIABLE_ANSWERS_PARAM = 'variableAnswers';

    /** Every request parameter that is an option rather than part of the recipe. */
    public const PARAMS = [
        self::CONFIGURATION_ONLY_PARAM,
        self::PAUSED_PARAM,
        self::IMPORT_KEY_PARAM,
        self::SOURCE_PARAM,
        self::VARIABLE_ANSWERS_PARAM,
    ];

    /** The longest import key kept. A longer one is cut, never refused. */
    public const MAX_IMPORT_KEY_LENGTH = 191;

    /** The most mapped columns a source keeps. */
    public const MAX_SOURCE_COLUMNS = 200;

    /** The most answers one import keeps. */
    public const MAX_VARIABLE_ANSWERS = 100;

    /**
     * @param array{kind: string, fileName: string|null, mapping: array<string, string>}|null $source
     * @param array<string, int> $variableAnswers Record id by variable identifier. 0 stands for an answer that was not a record id.
     */
    public function __construct(
        public readonly bool $configurationOnly = false,
        public readonly bool $paused = false,
        public readonly ?string $importKey = null,
        public readonly ?array $source = null,
        public readonly array $variableAnswers = []
    ) {
    }

    /**
     * The answers a request names, by variable identifier. Each value that is
     * a whole number of 1 or more, as a number or as digits, is kept as that
     * id. Any other value is kept as 0, so the answer check refuses it by
     * name rather than the import quietly treating it as unanswered. A key
     * that is not text is kept as text. Anything other than an object reads
     * as no answers. The first {@see MAX_VARIABLE_ANSWERS} are kept and the
     * rest dropped. The schema allows no more variables than that, so a
     * complete set of answers always fits.
     *
     * @return array<string, int>
     */
    public static function variableAnswersFrom(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $answers = [];

        foreach ($value as $identifier => $answer) {
            if (count($answers) >= self::MAX_VARIABLE_ANSWERS) {
                break;
            }

            $answers[(string) $identifier] = self::recordIdFrom($answer);
        }

        return $answers;
    }

    /**
     * A whole number of 1 or more, given as a number or as digits, else 0.
     */
    protected static function recordIdFrom(mixed $answer): int
    {
        if (is_int($answer)) {
            return max(0, $answer);
        }

        if (is_string($answer) && $answer !== '' && ctype_digit($answer)) {
            $digits = ltrim($answer, '0');

            // Eighteen digits always fit an int. A longer id is no record.
            return strlen($digits) <= 18 ? (int) $digits : 0;
        }

        return 0;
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
     * The options as the import job keeps them. `variableAnswers` is written
     * only when the request carried answers, so an import without variables
     * keeps the same options it always has. A reader takes a missing key as
     * no answers.
     *
     * @return array{configurationOnly: bool, paused: bool, importKey: string|null, source: array{kind: string, fileName: string|null, mapping: array<string, string>}|null, variableAnswers?: array<string, int>}
     */
    public function toArray(): array
    {
        $options = [
            self::CONFIGURATION_ONLY_PARAM => $this->configurationOnly,
            self::PAUSED_PARAM => $this->paused,
            self::IMPORT_KEY_PARAM => $this->importKey,
            self::SOURCE_PARAM => $this->source,
        ];

        if ($this->variableAnswers !== []) {
            $options[self::VARIABLE_ANSWERS_PARAM] = $this->variableAnswers;
        }

        return $options;
    }
}
