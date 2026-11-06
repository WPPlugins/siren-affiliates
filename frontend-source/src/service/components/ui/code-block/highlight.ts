import type { HighlighterCore, ThemedToken, ThemeRegistration } from 'shiki/core'

/** Languages Siren shows. Anything else renders as plain text. */
export type CodeLanguage = 'bash' | 'javascript' | 'typescript' | 'python' | 'php' | 'json' | 'html' | 'text'

export interface HighlightedToken {
  content: string
  /** Colour in the light theme. */
  light?: string
  /** Colour in the dark theme. */
  dark?: string
  italic?: boolean
}

const LANGUAGES: Record<Exclude<CodeLanguage, 'text'>, () => Promise<{ default: unknown }>> = {
  bash: () => import('@shikijs/langs/bash'),
  javascript: () => import('@shikijs/langs/javascript'),
  typescript: () => import('@shikijs/langs/typescript'),
  python: () => import('@shikijs/langs/python'),
  php: () => import('@shikijs/langs/php'),
  json: () => import('@shikijs/langs/json'),
  html: () => import('@shikijs/langs/html'),
}

/** Above this size the colours are not worth the wait. */
export const MAX_HIGHLIGHT_LENGTH = 30000

let highlighterPromise: Promise<HighlighterCore> | null = null

/**
 * The Siren Shiki theme from the website, with a light counterpart. The
 * highlighter, its regex engine, the themes and each grammar load on first
 * use as separate chunks, so a page with no code never pays for them.
 */
function getHighlighter(): Promise<HighlighterCore> {
  highlighterPromise ??= (async () => {
    const [core, engine, dark, light] = await Promise.all([
      import('shiki/core'),
      import('shiki/engine/javascript'),
      import('./siren-dark.json'),
      import('./siren-light.json'),
    ])
    return core.createHighlighterCore({
      themes: [dark.default as ThemeRegistration, light.default as ThemeRegistration],
      langs: [],
      engine: engine.createJavaScriptRegexEngine(),
    })
  })()
  highlighterPromise.catch(() => {
    highlighterPromise = null
  })
  return highlighterPromise
}

function isHighlightable(language: CodeLanguage): language is Exclude<CodeLanguage, 'text'> {
  return language in LANGUAGES
}

/** Tokens per line, or null when the text stays plain. */
export async function highlightCode(code: string, language: CodeLanguage): Promise<HighlightedToken[][] | null> {
  if (!isHighlightable(language) || code.length > MAX_HIGHLIGHT_LENGTH) return null
  const highlighter = await getHighlighter()
  const grammar = await LANGUAGES[language]()
  await highlighter.loadLanguage(grammar.default as Parameters<HighlighterCore['loadLanguage']>[0])
  const lines = highlighter.codeToTokensWithThemes(code, {
    lang: language,
    themes: { light: 'siren-light', dark: 'siren' },
  })
  return lines.map((line) =>
    line.map((token) => {
      const variants = (token as ThemedToken & { variants: Record<string, ThemedToken> }).variants
      return {
        content: token.content,
        light: variants.light?.color,
        dark: variants.dark?.color,
        italic: ((variants.dark?.fontStyle ?? 0) & 1) === 1,
      }
    }),
  )
}
