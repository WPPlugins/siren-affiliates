import type { TriggerEvent, TriggerEventStatus } from '@core/types/trigger-event'

type Translate = (text: string) => string

export function statusLabels(translate: Translate): Record<TriggerEventStatus, string> {
  return {
    available: translate('Available'),
    needs_integration: translate('Needs an integration'),
    needs_upgrade: translate('Needs an upgrade'),
  }
}

/** Calm on purpose. The words say what each status means. */
export const statusColors: Record<TriggerEventStatus, string> = {
  available: 'status-badge status-blue',
  needs_integration: 'status-badge status-gray',
  needs_upgrade: 'status-badge status-gray',
}

/** "essentials" becomes "Essentials". Edition names are proper nouns and are not translated. */
export function editionName(edition: string): string {
  if (edition === 'cloud') return 'Siren Cloud'
  return edition.charAt(0).toUpperCase() + edition.slice(1)
}

/** Fills `{name}` placeholders, so a sentence is translated whole. */
export function fill(template: string, values: Record<string, string | number>): string {
  return template.replace(/\{(\w+)\}/g, (match, name: string) => (name in values ? String(values[name]) : match))
}

function capitalized(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1)
}

/** Names as one phrase: "A", "A and B", "A, B and C". */
export function namesList(names: string[], translate: Translate): string {
  if (names.length < 2) return names.join('')
  return fill(translate('{names} and {last}'), { names: names.slice(0, -1).join(', '), last: names[names.length - 1] })
}

/**
 * What an event is missing without an integration, as a sentence. An example the
 * need already names adds nothing, so a need with no other example stands alone.
 */
export function needSentence(event: TriggerEvent, translate: Translate): string | null {
  const need = event.integrationNeed
  if (!need) return null

  const examples = event.integrations.map((integration) => integration.name).filter((name) => !need.toLowerCase().includes(name.toLowerCase()))

  if (examples.length === 0) {
    return fill(event.needsEdition ? translate('It also needs {need}.') : translate('It needs {need}.'), { need })
  }

  return fill(event.needsEdition ? translate('It also needs {need}, such as {names}.') : translate('It needs {need}, such as {names}.'), {
    need,
    names: namesList(examples, translate),
  })
}

/** What would make an event work, or where it comes from once it does, in a few words. */
export function needsWords(event: TriggerEvent, translate: Translate): string {
  if (event.fromPlugin) return translate('Added by a plugin')

  if (event.status === 'needs_upgrade' && event.needsEdition) {
    const edition = editionName(event.needsEdition)
    return event.integrationNeed
      ? fill(translate('The {edition} edition and {need}'), { edition, need: event.integrationNeed })
      : fill(translate('The {edition} edition'), { edition })
  }

  if (event.status === 'needs_integration') {
    return event.integrationNeed ? capitalized(event.integrationNeed) : translate('An integration')
  }

  if (event.firesWith) return event.firesWith

  const supplied = event.stores.filter((store) => store.supplied).length
  if (event.stores.length > 1 && supplied < event.stores.length) {
    return fill(translate('Nothing more, with an integration on {count} of {total} stores'), { count: supplied, total: event.stores.length })
  }

  return translate('Nothing more')
}
