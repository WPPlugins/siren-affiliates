import { useMemo } from 'react'
import { TranslationProvider, type TranslationFunctions } from '@service/i18n'

declare global {
  interface Window {
    wp?: {
      i18n?: {
        __: (text: string, domain?: string) => string
        _x: (text: string, context: string, domain?: string) => string
        _n: (singular: string, plural: string, count: number, domain?: string) => string
        _nx: (singular: string, plural: string, count: number, context: string, domain?: string) => string
      }
    }
  }
}

const TEXT_DOMAIN = 'siren'

export function WordPressTranslationProvider({ children }: { children: React.ReactNode }) {
  const fns = useMemo<TranslationFunctions>(() => {
    const wpI18n = window.wp?.i18n

    if (!wpI18n) {
      // Fallback if wp.i18n isn't loaded (shouldn't happen in wp-admin)
      return {
        translate: (text) => text,
        translatePlural: (singular, plural, count) => (count === 1 ? singular : plural),
      }
    }

    return {
      translate: (text, context) =>
        context ? wpI18n._x(text, context, TEXT_DOMAIN) : wpI18n.__(text, TEXT_DOMAIN),
      translatePlural: (singular, plural, count, context) =>
        context
          ? wpI18n._nx(singular, plural, count, context, TEXT_DOMAIN)
          : wpI18n._n(singular, plural, count, TEXT_DOMAIN),
    }
  }, [])

  return <TranslationProvider value={fns}>{children}</TranslationProvider>
}
