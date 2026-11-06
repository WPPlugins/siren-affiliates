/** The longest key, as the server keeps it. */
export const CUSTOM_FIELD_KEY_LENGTH = 64

/** The longest value, in characters, as the server keeps it. */
export const CUSTOM_FIELD_VALUE_LENGTH = 1000

/**
 * Turns a name, such as "Old affiliate ID", into the key the server keeps,
 * `old_affiliate_id`, by the same rules: words written together are split,
 * accents dropped, anything that is not a letter or digit becomes one
 * underscore, and a name that starts with a digit gets `field_` in front.
 * Returns null when nothing usable is left.
 */
export function toCustomFieldKey(name: string): string | null {
  let key = name.trim().replace(/([a-z0-9])(?=[A-Z])/g, '$1 ')
  key = key.normalize('NFD').replace(/\p{M}+/gu, '').replace(/ß/g, 'ss')
  key = key.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '')

  if (key === '') {
    return null
  }

  if (!/^[a-z]/.test(key)) {
    key = `field_${key}`
  }

  key = key.slice(0, CUSTOM_FIELD_KEY_LENGTH).replace(/_+$/, '')

  return /^[a-z][a-z0-9_]{0,63}$/.test(key) ? key : null
}
