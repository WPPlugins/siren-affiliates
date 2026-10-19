/** The id of the element a skip link moves focus to. Put it on the page's <main>. */
export const MAIN_CONTENT_ID = 'main-content'

/**
 * A "Skip to content" link, the first thing in the tab order.
 *
 * It is hidden until it has keyboard focus. Someone using a keyboard or a
 * screen reader presses it once and lands in the page content, past the whole
 * sidebar they would otherwise tab through on every screen.
 */
export function SkipToContent({ label = 'Skip to content' }: { label?: string }) {
  return (
    <a
      href={`#${MAIN_CONTENT_ID}`}
      className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground focus:shadow-lg focus:outline-none focus:ring-2 focus:ring-ring"
      onClick={(event) => {
        // A hash link would add a history entry and fight the router. Move
        // focus by hand and leave the address alone.
        event.preventDefault()
        const main = document.getElementById(MAIN_CONTENT_ID)
        main?.focus()
        main?.scrollIntoView()
      }}
    >
      {label}
    </a>
  )
}
