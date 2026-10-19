import { z } from 'zod'

/**
 * A JSON object field that tolerates PHP's empty-associative-array quirk.
 *
 * PHP cannot distinguish an empty map from an empty list: an associative array
 * that never had a key assigned serializes as `[]` (a JSON array), not `{}`.
 * Backends that build a map by accumulating into `$args = []` therefore emit
 * `[]` whenever the map is empty. A plain `z.record(...)` rejects that with
 * "Expected object, received array", and because the API boundary parses the
 * whole response at once, a single empty map blanks an entire table.
 *
 * This preprocessor coerces an empty array back into an object before record
 * validation, so an empty map is accepted as `{}`. Non-empty arrays are left
 * untouched and still fail validation as they should.
 */
export const EmptyTolerantRecordSchema = z.preprocess(
  (value) => (Array.isArray(value) && value.length === 0 ? {} : value),
  z.record(z.unknown())
)
