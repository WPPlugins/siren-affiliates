import { unlabeledEntries, type ImportJobSnapshot } from '@service/api/recipes'

/**
 * The free plugin's stand-in for what a paid edition adds to the recipe
 * screens (see lite-paid-sources.json). Every entry of a section this screen
 * has no label for was handled and not imported.
 */
export function entriesNotImported(snapshot: ImportJobSnapshot): number {
  return unlabeledEntries(snapshot)
}

/** The plain list of what a recipe file can declare. */
export function recipeContents(): string | null {
  return null
}

/** No section nouns of a paid edition's own. */
export function enrollerSectionNouns(): Partial<Record<string, [string, string]>> {
  return {}
}

/** No Export tab stanzas of a paid edition's own. */
export function enrollerExportStanzas(): Array<{ type: string; label: string }> {
  return []
}

/** No export reasons of a paid edition's own. */
export function enrollerExportSkipReasons(): Record<string, string> {
  return {}
}

/** This build switches nothing in a recipe on, so no row says so. */
export function enrollerSwitchLine(): string {
  return ''
}
