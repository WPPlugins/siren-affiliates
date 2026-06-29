import { createContext, useContext } from 'react'

export interface TranslationFunctions {
  translate: (text: string, context?: string) => string
  translatePlural: (singular: string, plural: string, count: number, context?: string) => string
}

const TranslationContext = createContext<TranslationFunctions>({
  translate: (text) => text,
  translatePlural: (singular, plural, count) => (count === 1 ? singular : plural),
})

export function TranslationProvider({ value, children }: { value: TranslationFunctions; children: React.ReactNode }) {
  return <TranslationContext.Provider value={value}>{children}</TranslationContext.Provider>
}

export function useTranslation(): TranslationFunctions {
  return useContext(TranslationContext)
}
