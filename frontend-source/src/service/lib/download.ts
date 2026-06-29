/**
 * Kick a browser download for an in-memory JSON payload. The `prefix` lets
 * callers distinguish, e.g., `siren-logs-...` from `siren-export-...` while
 * sharing the timestamped suffix.
 */
export function downloadAsJsonFile(payload: unknown, prefix: string): void {
  const filename = buildFilename(prefix)
  const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' })
  const url = URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.href = url
  anchor.download = filename
  document.body.appendChild(anchor)
  anchor.click()
  document.body.removeChild(anchor)
  URL.revokeObjectURL(url)
}

function buildFilename(prefix: string): string {
  const ts = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19)
  return `${prefix}-${ts}.json`
}
