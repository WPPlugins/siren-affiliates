import { createElement, type ComponentType } from 'react'
import { collaboratorImport } from '../collaborators/import/definition'
import { productImport } from '../products/import/definition'
import { ImportSteps, type ImportStepsProps } from './CsvImport'
import type { ImportFieldDefinition, ImportTypeDefinition } from './types'

/** An import type as the shared screens see it, whatever its choices and lookups. */
export interface RegisteredImportType {
  type: string
  /** "Collaborators" */
  name: string
  /** One line on what a row is. */
  description: string
  fields: ImportFieldDefinition[]
  /** The type's steps, from its columns to its result. */
  Steps: ComponentType<ImportStepsProps>
  /** How many screens its steps take. */
  screens: number
}

/** Wraps a definition so screens can hold any type. */
export function registerImportType<Choices, Lookups>(definition: ImportTypeDefinition<Choices, Lookups>): RegisteredImportType {
  const Steps = (props: ImportStepsProps) => createElement(ImportSteps<Choices, Lookups>, { ...props, definition })
  return {
    type: definition.type,
    name: definition.name,
    description: definition.description,
    fields: definition.fields,
    Steps,
    screens: definition.ChoicesStep ? 4 : 3,
  }
}

/** Every kind of record a CSV file can import. Add a definition here to offer another. */
export const IMPORT_TYPES: RegisteredImportType[] = [registerImportType(collaboratorImport), registerImportType(productImport)]

export function findImportType(type: string): RegisteredImportType | null {
  return IMPORT_TYPES.find((each) => each.type === type) ?? null
}

function normalizeHeader(header: string): string {
  return header.toLowerCase().replace(/[^a-z0-9]/g, '')
}

/**
 * How well a file's headers fit a type: one point for each header a field's
 * spelling matches, and one more for each required field found.
 */
export function scoreImportType(headers: string[], type: Pick<RegisteredImportType, 'fields'>): number {
  const names = headers.map(normalizeHeader)
  const matched = type.fields.filter((field) => names.some((name) => field.synonyms.includes(name)))
  return matched.length + matched.filter((field) => field.required).length
}

/** The registered types, best fit for these headers first, each with its score. */
export function suggestImportTypes(headers: string[], types: RegisteredImportType[] = IMPORT_TYPES): Array<{ type: RegisteredImportType; score: number }> {
  return types
    .map((type, index) => ({ type, score: scoreImportType(headers, type), index }))
    .sort((a, b) => b.score - a.score || a.index - b.index)
    .map(({ type, score }) => ({ type, score }))
}
