import type { ImportJobSnapshot } from '@service/api/recipes'
import { fieldId } from './mapping'
import { lineOfKey } from './rows'
import type { ColumnMapping, ImportRowResult } from './types'

/** Characters that make a spreadsheet read a cell as a formula. */
const FORMULA_TRIGGERS = ['=', '+', '-', '@', '\t', '\r']

/**
 * A cell a spreadsheet won't run as a formula. A text cell that starts with
 * `=`, `+`, `-`, `@`, a tab or a carriage return gets a quote in front, as the
 * server's CsvWriter does. A plain number stays as it is.
 */
export function neutralizeCell(value: string | number | null | undefined): string {
  if (value === null || value === undefined) return ''
  if (typeof value === 'number') return String(value)
  if (value === '' || /^[+-]?\d+(\.\d+)?$/.test(value)) return value
  return FORMULA_TRIGGERS.includes(value[0]) ? `'${value}` : value
}

/** One CSV cell: neutralized, then quoted where CSV needs it. */
export function csvCell(value: string | number | null | undefined): string {
  const text = neutralizeCell(value)
  return /[,"\n\r\t]/.test(text) || text !== text.trim() ? `"${text.replace(/"/g, '""')}"` : text
}

/** Why a row ended as it did, with any notes on a row that was still imported. */
export function resultReason(result: ImportRowResult): string {
  return [result.reason, ...result.notes].filter((each): each is string => Boolean(each && each.trim())).join(' ')
}

/** The results as CSV text: row, the row's label (such as email), outcome, reason. */
export function resultsCsv(results: ImportRowResult[], labelHeader = 'email'): string {
  const lines = [['row', labelHeader, 'outcome', 'reason'].join(',')]
  for (const result of results) {
    const line = lineOfKey(result.key)
    lines.push([csvCell(line ?? result.key), csvCell(result.label), csvCell(result.outcome), csvCell(resultReason(result))].join(','))
  }
  return `${lines.join('\r\n')}\r\n`
}

/** Hands the browser a file to save. */
export function downloadText(fileName: string, text: string, type = 'text/csv;charset=utf-8'): void {
  const blob = new Blob([text], { type })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = fileName
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(url), 0)
}

/** The results file's name, from the imported file's. */
export function resultsFileName(fileName: string): string {
  const base = fileName.replace(/\.[^.]*$/, '') || 'collaborators'
  return `${base}-results.csv`
}

async function sha256Hex(text: string): Promise<string> {
  const bytes = new TextEncoder().encode(text)
  const digest = await crypto.subtle.digest('SHA-256', bytes)
  return [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('')
}

/**
 * The name this import goes by, so applying the same file with the same
 * mapping, choices and fixes twice opens the first import instead of running
 * again. Any change makes a new key.
 */
export async function importKeyFor(
  fileText: string,
  mapping: ColumnMapping[],
  choices: unknown,
  fixes: { edits: Record<number, Record<number, string>>; dropped: number[] } = { edits: {}, dropped: [] }
): Promise<string> {
  // Ids picked in another order are the same choice.
  const sortedNumbers = (_key: string, value: unknown) =>
    Array.isArray(value) && value.every((each) => typeof each === 'number') ? [...value].sort((a, b) => a - b) : value
  const settings = JSON.stringify(
    { mapping: mapping.map(fieldId), choices, edits: fixes.edits, dropped: [...fixes.dropped].sort((a, b) => a - b) },
    sortedNumbers
  )
  return `csv:${await sha256Hex(`${fileText}\n${settings}`)}`
}

export function isFinished(snapshot: ImportJobSnapshot | null): boolean {
  return snapshot?.status === 'complete' || snapshot?.status === 'failed'
}

/** The recipe file's name, from the imported file's: people.csv becomes people.recipe.json. */
export function recipeFileName(fileName: string): string {
  return `${fileName.replace(/\.[^.]*$/, '') || 'import'}.recipe.json`
}
