/**
 * The kinds of org-wide store records with a list page of their own:
 * Customers, Products and Coupon codes.
 */
export type RecordListKind = 'customer' | 'product' | 'coupon'

/**
 * Where the CSV import opens for each kind, or null while the importer
 * doesn't take that kind yet. An empty list page offers an Import button
 * only for a kind with a path here.
 *
 * The CSV importer takes the record type as a parameter. It takes products
 * (`/products/import`), and collaborators, whose list page has its own
 * Import button (`/collaborators/import`). The branch that teaches it
 * another kind sets that kind's path here.
 */
export const RECORD_IMPORT_PATHS: Record<RecordListKind, string | null> = {
  customer: null,
  product: '/products/import',
  coupon: null,
}

/** The import path for a kind, or null when its records can't be imported yet. */
export function recordImportPath(kind: RecordListKind): string | null {
  return RECORD_IMPORT_PATHS[kind]
}
