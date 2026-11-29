import { unlabeledEntries, type ImportJobSnapshot } from '@service/api/recipes'
import { fill, useTranslation } from '@service/i18n'

/**
 * The free plugin's stand-in for what a paid edition lists after a recipe
 * import (see lite-paid-sources.json). It names nothing, and says how many of
 * the recipe's entries this edition did not set up, so someone who opens the
 * import later still learns that part of the recipe is missing and why. The
 * preview named each one before the import.
 */
export function ImportResultsMore({ snapshot }: { snapshot: ImportJobSnapshot }) {
  const { translate } = useTranslation()
  const count = unlabeledEntries(snapshot)

  if (count === 0) return null

  return (
    <p className="text-sm text-muted-foreground">
      {count === 1
        ? translate('1 of the recipe\'s entries wasn\'t set up, because this edition of Siren doesn\'t include it.')
        : fill(translate('{count} of the recipe\'s entries weren\'t set up, because this edition of Siren doesn\'t include them.'), { count: count.toLocaleString() })}
    </p>
  )
}
