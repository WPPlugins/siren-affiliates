/** A line drawn for the comparison says which bucket it reads. Every other line says what it measures. */
export function tipLineName(
  config: { name: string; tipName?: string; compare?: boolean; dateKey?: string } | undefined,
  row: Record<string, unknown> | undefined,
  fallback: string,
): string {
  if (!config) return fallback
  const date = config.compare && config.dateKey ? row?.[config.dateKey] : undefined
  if (date) return `vs ${String(date)}`
  return config.tipName ?? config.name
}
