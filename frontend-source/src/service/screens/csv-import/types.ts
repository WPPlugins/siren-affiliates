import type { ComponentType } from 'react'
import type { ImportJobSnapshot, PreviewSectionType, RecipeData } from '@service/api/recipes'
import type { ImportInvitationEditorProps, PlanCheck } from '@service/contexts/platform'
import type { CsvRow } from './csv'

/** One field a CSV column can fill. */
export interface ImportFieldDefinition {
  /** The id the mapping stores, such as `email`. Never `meta` or `skip`. */
  id: string
  /** The name in the dropdown. */
  label: string
  /** Header spellings that suggest it, lower case with spaces, dashes and underscores taken out. */
  synonyms: string[]
  /** The import can't go on until a column fills it. */
  required?: boolean
  /** What to say while no column fills a required field. */
  requiredMessage?: string
  /** A cell may list several, separated by commas or semicolons. */
  multi?: boolean
  /** A line under the columns on what the field's cells take. */
  hint?: string
}

/** One column's mapping: a field id, `meta` with its key for a custom field, or `skip`. */
export interface ColumnMapping {
  field: string
  metaKey?: string
}

/** One thing wrong with a row, and the column to fix it in when there is one. */
export interface RowProblem {
  field: string
  message: string
  column?: number
}

/** The recipe an import type built from the rows. */
export interface BuiltRecipe {
  recipe: RecipeData
  /** Problems found in the browser, by row key. Those rows are left out of the recipe. */
  rowProblems: Record<string, RowProblem[]>
  /** The keys of the rows the recipe holds, in file order. */
  keys: string[]
}

export interface BuildInput<Choices, Lookups> {
  fileName: string
  headers: string[]
  rows: CsvRow[]
  mapping: ColumnMapping[]
  choices: Choices
  lookups: Lookups
  /** Whether this import may send emails. When false, no row asks for one. */
  emailsAllowed?: boolean
}

/** What happened to one row. */
export interface ImportRowResult {
  key: string
  /** What the row goes by, such as an email address. */
  label: string
  outcome: 'added' | 'updated' | 'skipped' | 'failed'
  reason: string | null
  notes: string[]
  /** Whether the row was sent an email, for types that send them. */
  emailed?: boolean
}

export interface ImportSummary {
  added: number
  updated: number
  skipped: number
  failed: number
  /** Emails the import queued, for types that send them. */
  emailed: number
}

/** What the choices screen gets. */
export interface ImportChoicesStepProps<Choices, Lookups> {
  lookups: Lookups
  choices: Choices
  onChange: (patch: Partial<Choices>) => void
  /** The platform's email editor, when this import may send email. */
  editor: ComponentType<ImportInvitationEditorProps> | null
  compact: boolean
  planAllows: PlanCheck
}

/**
 * One kind of record a CSV file can import, such as collaborators. The
 * importer reads the file, maps its columns to these fields, and hands the
 * rows to `buildRecipe`. The recipe goes through the same preview and apply
 * as every other recipe, so a CSV import writes nothing a recipe can't.
 */
export interface ImportTypeDefinition<Choices = unknown, Lookups = unknown> {
  /** The recipe stanza the rows become, and the preview section to read. */
  type: PreviewSectionType
  /** The name the type step shows, such as "Collaborators". */
  name: string
  /** One line on what a row is. */
  description: string
  /** The list the result links to, such as /collaborators. */
  listPath?: string
  nouns: {
    /** "collaborator" */
    one: string
    /** "collaborators" */
    many: string
    /** What a row stands for in copy, such as "person" and "people". */
    rowOne: string
    rowMany: string
  }
  fields: ImportFieldDefinition[]
  /** Whether a column can be kept as a custom field. */
  customFields: boolean
  /** Fields this org's plan or this build lacks. */
  hiddenFields?: (planAllows: PlanCheck) => string[]
  defaultChoices: Choices
  emptyLookups: Lookups
  /** The records names in the file resolve against. */
  loadLookups: (planAllows: PlanCheck) => Promise<Lookups>
  buildRecipe: (input: BuildInput<Choices, Lookups>) => BuiltRecipe
  /** The column a field named in a server problem is fixed in. */
  columnForField: (field: string, mapping: ColumnMapping[]) => number | undefined
  /** The column that names each row in lists, such as the email address. */
  labelField: string
  /** The results file's header for what each row goes by, when it isn't the label field. */
  resultLabelHeader?: string
  /** The check screen's names for its counts. */
  countLabels?: { added: string; existing: string }
  /** Mapping rules beyond each required field, such as needing one of two columns. */
  mappingProblems?: (headers: string[], mapping: ColumnMapping[]) => string[]
  /** A line on the mapping screen about these headers, such as columns Siren doesn't keep. */
  mappingNote?: (headers: string[]) => string | null
  /** The choices screen. Without one the import skips it. */
  ChoicesStep?: ComponentType<ImportChoicesStepProps<Choices, Lookups>>
  /** A control beside the count of records already in Siren. */
  ExistingChoice?: ComponentType<{ choices: Choices; onChange: (patch: Partial<Choices>) => void }>
  /** How many entries the import writes, from the preview's counts. */
  importCount?: (counts: { added: number; existing: number }, choices: Choices) => number
  /** Imports that can email people say how. */
  emails?: {
    /** Whether these choices send any email. */
    sends: (choices: Choices) => boolean
    /** A one-entry recipe that asks the preview whether this site can send them. */
    probe: (recipe: RecipeData, key: string) => RecipeData
  }
  /** What the job says happened, row by row. */
  readResults: (snapshot: ImportJobSnapshot) => { results: ImportRowResult[]; summary: ImportSummary }
}
