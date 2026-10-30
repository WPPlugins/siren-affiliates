import { usePlatform } from '@service/contexts/platform'

/**
 * Whether the platform turned the integration preview on for the org. Only
 * Siren Cloud has one.
 */
export function useIntegrationPreview(): boolean {
  // A screen test may stand in a platform with no capabilities at all.
  return usePlatform().capabilities?.integrationPreview === true
}

/**
 * An integration's name in a picker, marked when it's only a preview.
 */
export function previewLabel(label: string, preview: boolean | undefined, translate: (text: string) => string): string {
  return preview ? `${label} (${translate('preview')})` : label
}
