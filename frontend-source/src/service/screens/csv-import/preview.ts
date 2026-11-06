import type { CollaboratorPreviewEntry } from '@service/api/recipes'
import type { BuiltRecipe, ColumnMapping, RowProblem } from './types'

/** What the preview says about one entry. Any recipe stanza reports in this shape. */
export type PreviewEntry = Pick<CollaboratorPreviewEntry, 'problems' | 'notices'> & Partial<Pick<CollaboratorPreviewEntry, 'match'>>

/** How the preview sorted the rows. */
export interface PreviewCounts {
  /** New records the import adds. */
  added: number
  /** Records already in Siren. */
  existing: number
  /** Rows with a problem, found in the browser or by the server. */
  errors: number
}

/**
 * Every row's problems: the browser's and the server's, with the column to
 * fix each in. Rows the merchant dropped are already out of the recipe.
 */
export function allRowProblems(
  built: BuiltRecipe,
  entries: Record<string, PreviewEntry> | undefined,
  mapping: ColumnMapping[],
  columnForField: (field: string, mapping: ColumnMapping[]) => number | undefined
): Record<string, RowProblem[]> {
  const all: Record<string, RowProblem[]> = { ...built.rowProblems }
  for (const key of built.keys) {
    const problems = entries?.[key]?.problems ?? []
    if (problems.length === 0) continue
    all[key] = problems.map((each) => {
      const column = columnForField(each.field, mapping)
      return column === undefined ? { field: each.field, message: each.message } : { field: each.field, message: each.message, column }
    })
  }
  return all
}

/** Counts new, existing and error rows. An entry the server said nothing about is new. */
export function previewCounts(built: BuiltRecipe, entries: Record<string, PreviewEntry> | undefined): PreviewCounts {
  let added = 0
  let existing = 0
  let errors = Object.keys(built.rowProblems).length
  for (const key of built.keys) {
    const entry = entries?.[key]
    if ((entry?.problems ?? []).length > 0) errors++
    else if (entry?.match === 'existing') existing++
    else added++
  }
  return { added, existing, errors }
}
