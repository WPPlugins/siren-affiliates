/** A capability as words for "The Essentials plan includes program groups.", such as `program-groups`. */
export function featureName(capability: string | undefined, translate: (text: string) => string): string {
  return (capability ?? '').replace(/[-_]+/g, ' ').trim() || translate('this feature')
}
