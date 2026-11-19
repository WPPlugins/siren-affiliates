import type { TriggerEvent, TriggerEventStatus } from '@core/types/trigger-event'
export { fill } from '@core/fill'
import { fill } from '@core/fill'
import { namesList } from '@service/i18n/text'

type Translate = (text: string) => string

export function statusLabels(translate: Translate): Record<TriggerEventStatus, string> {
  return {
    available: translate('Available'),
    needs_integration: translate('Needs an integration'),
    needs_upgrade: translate('Needs an upgrade'),
    archived: translate('Archived'),
  }
}

/** Calm on purpose. The words say what each status means. */
export const statusColors: Record<TriggerEventStatus, string> = {
  available: 'status-badge status-blue',
  needs_integration: 'status-badge status-gray',
  needs_upgrade: 'status-badge status-gray',
  archived: 'status-badge status-gray',
}

/** "essentials" becomes "Essentials". Edition names are proper nouns and are not translated. */
export function editionName(edition: string): string {
  if (edition === 'cloud') return 'Siren Cloud'
  return edition.charAt(0).toUpperCase() + edition.slice(1)
}

/** An event's page. An id such as `custom:12` keeps its colon readable. */
export function eventPath(id: string): string {
  return `/events/${encodeURIComponent(id).replace(/%3A/gi, ':')}`
}

function capitalized(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1)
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

  if (event.status === 'archived') return translate('It\'s archived')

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
