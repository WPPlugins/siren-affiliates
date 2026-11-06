/** The key a row goes by in the recipe, the preview and the results. */
export function rowKey(line: number): string {
  return `row-${line}`
}

/** The line number in a row key, or null. */
export function lineOfKey(key: string): number | null {
  const match = /^row-(\d+)$/.exec(key)
  return match ? Number(match[1]) : null
}

/** A cell that lists several names or codes, split on commas and semicolons, without repeats. */
export function splitList(cell: string): string[] {
  const seen = new Set<string>()
  const items: string[] = []
  for (const part of cell.split(/[,;]/)) {
    const item = part.trim()
    if (item === '' || seen.has(item.toLowerCase())) continue
    seen.add(item.toLowerCase())
    items.push(item)
  }
  return items
}
