/**
 * Reads a CSV file in the browser, as RFC 4180 describes it: fields in double
 * quotes may hold the delimiter, line breaks and quotes written twice. Rows
 * end in CRLF or LF. A UTF-8 byte order mark at the start is dropped, and the
 * delimiter (comma, semicolon or tab) is read from the header line, since a
 * spreadsheet saved in many European locales writes semicolons.
 */

export type CsvDelimiter = ',' | ';' | '\t'

/** One data row, with the line number a spreadsheet shows for it. The header is line 1. */
export interface CsvRow {
  line: number
  cells: string[]
}

export interface ParsedCsv {
  headers: string[]
  rows: CsvRow[]
  delimiter: CsvDelimiter
}

/** The most data rows one import takes. */
export const MAX_IMPORT_ROWS = 20000

export type CsvProblem = 'empty' | 'noHeader' | 'noRows' | 'tooBig'

export type CsvParseResult =
  | { ok: true; csv: ParsedCsv }
  | { ok: false; problem: CsvProblem; rowCount?: number }

const DELIMITERS: CsvDelimiter[] = [',', ';', '\t']

/** The text of the first record, which may run over several lines inside quotes. */
function firstRecordText(text: string): string {
  let quoted = false
  for (let i = 0; i < text.length; i++) {
    const char = text[i]
    if (char === '"') quoted = !quoted
    else if (!quoted && (char === '\n' || char === '\r')) return text.slice(0, i)
  }
  return text
}

/**
 * The delimiter the header line uses: whichever of comma, semicolon and tab
 * appears most outside quotes. A header with none of them is one column, read
 * as comma separated.
 */
export function detectDelimiter(text: string): CsvDelimiter {
  const header = firstRecordText(text)
  const counts: Record<CsvDelimiter, number> = { ',': 0, ';': 0, '\t': 0 }
  let quoted = false
  for (const char of header) {
    if (char === '"') quoted = !quoted
    else if (!quoted && char in counts) counts[char as CsvDelimiter]++
  }

  return DELIMITERS.reduce((best, each) => (counts[each] > counts[best] ? each : best), ',' as CsvDelimiter)
}

/** Splits CSV text into records of fields. The text has no byte order mark. */
export function parseCsvRecords(text: string, delimiter: CsvDelimiter): string[][] {
  const records: string[][] = []
  let record: string[] = []
  let field = ''
  let quoted = false
  let i = 0

  const endField = () => {
    record.push(field)
    field = ''
  }
  const endRecord = () => {
    endField()
    records.push(record)
    record = []
  }

  while (i < text.length) {
    const char = text[i]

    if (quoted) {
      if (char === '"') {
        if (text[i + 1] === '"') {
          field += '"'
          i += 2
          continue
        }
        quoted = false
        i++
        continue
      }
      field += char
      i++
      continue
    }

    if (char === '"' && field === '') {
      quoted = true
      i++
    } else if (char === delimiter) {
      endField()
      i++
    } else if (char === '\r') {
      endRecord()
      i += text[i + 1] === '\n' ? 2 : 1
    } else if (char === '\n') {
      endRecord()
      i++
    } else {
      field += char
      i++
    }
  }

  // The last record, unless the text ended with a line break.
  if (field !== '' || record.length > 0) endRecord()

  return records
}

/** Header names, trimmed, with a name for a blank one and a number on a repeat, so each is unique. */
function headerNames(raw: string[]): string[] {
  const seen = new Map<string, number>()
  return raw.map((cell, index) => {
    const base = cell.trim() === '' ? `Column ${index + 1}` : cell.trim()
    const times = (seen.get(base.toLowerCase()) ?? 0) + 1
    seen.set(base.toLowerCase(), times)
    return times === 1 ? base : `${base} (${times})`
  })
}

const isBlank = (cells: string[]) => cells.every((cell) => cell.trim() === '')

/**
 * Reads a whole file. The first row that holds anything is the header. Blank
 * rows are left out, and each data row keeps its spreadsheet line number.
 */
export function parseCsv(input: string): CsvParseResult {
  const text = input.charCodeAt(0) === 0xfeff ? input.slice(1) : input

  if (text.trim() === '') {
    return { ok: false, problem: 'empty' }
  }

  const delimiter = detectDelimiter(text)
  const records = parseCsvRecords(text, delimiter)
  const headerIndex = records.findIndex((record) => !isBlank(record))

  if (headerIndex < 0) {
    return { ok: false, problem: 'empty' }
  }

  const rawHeader = records[headerIndex]
  if (rawHeader.some((cell) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(cell.trim()))) {
    // The first row holds an email address, so it is a person, not a header.
    return { ok: false, problem: 'noHeader' }
  }
  const headers = headerNames(rawHeader)

  const rows: CsvRow[] = []
  for (let index = headerIndex + 1; index < records.length; index++) {
    const record = records[index]
    if (isBlank(record)) continue
    const cells = headers.map((_, column) => record[column] ?? '')
    rows.push({ line: index + 1, cells })
  }

  if (rows.length === 0) {
    return { ok: false, problem: 'noRows' }
  }

  if (rows.length > MAX_IMPORT_ROWS) {
    return { ok: false, problem: 'tooBig', rowCount: rows.length }
  }

  return { ok: true, csv: { headers, rows, delimiter } }
}

/** What to tell the merchant about a file that can't be read. */
export function csvProblemMessage(problem: CsvProblem, rowCount?: number): string {
  switch (problem) {
    case 'empty':
      return 'This file is empty. Choose a CSV file with a header row and at least one person.'
    case 'noHeader':
      return 'This file has no header row. Add a first row that names each column, such as Email and Name, and try again.'
    case 'noRows':
      return 'This file has a header row but no people under it. Add at least one row and try again.'
    case 'tooBig':
      return `This file has ${(rowCount ?? 0).toLocaleString()} rows, and one import takes up to ${MAX_IMPORT_ROWS.toLocaleString()}. Split it into smaller files and import each one.`
  }
}
