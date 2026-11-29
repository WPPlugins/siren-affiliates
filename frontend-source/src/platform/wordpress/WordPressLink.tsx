import { forwardRef, MouseEvent, useCallback } from 'react'
import { useNavigate } from 'react-router-dom'
import { buildWordPressUrl, isCrossPageNavigation } from './wordPressPages'

interface WordPressLinkProps extends React.AnchorHTMLAttributes<HTMLAnchorElement> {
  to: string
  replace?: boolean
  children: React.ReactNode
}

/**
 * A Link component for WordPress that generates proper URLs for navigation.
 *
 * - For same-page links: Uses React Router's navigate() for SPA navigation
 * - For cross-page links: Does a full page load to switch WordPress pages
 * - For middle-click/Ctrl+click: Generates full WordPress admin URL with ?route= param
 *
 * This allows users to navigate between different Siren pages and open links in new tabs.
 */
export const WordPressLink = forwardRef<HTMLAnchorElement, WordPressLinkProps>(
  function WordPressLink({ to, replace = false, children, onClick, target, ...props }, ref) {
    const navigate = useNavigate()

    const handleClick = useCallback(
      (e: MouseEvent<HTMLAnchorElement>) => {
        // Call any additional onClick handler
        if (onClick) {
          onClick(e)
        }

        // Don't handle if default was prevented
        if (e.defaultPrevented) {
          return
        }

        // A link meant for another tab stays with the browser
        if (target && target !== '_self') {
          return
        }

        // Only handle left-clicks without modifier keys
        if (
          e.button === 0 && // Left click
          !e.metaKey && // Not Cmd (Mac)
          !e.ctrlKey && // Not Ctrl
          !e.shiftKey && // Not Shift
          !e.altKey // Not Alt
        ) {
          // For cross-page navigation, let the browser do a full page load
          if (isCrossPageNavigation(to)) {
            // Don't prevent default - let the browser navigate to the href
            return
          }

          // For same-page navigation, use SPA navigation
          e.preventDefault()
          navigate(to, { replace })
        }
        // For middle-click, Ctrl+click, etc., let the browser handle it
        // The href attribute will be the full WordPress URL
      },
      [to, replace, target, navigate, onClick]
    )

    return (
      <a
        ref={ref}
        href={buildWordPressUrl(to)}
        onClick={handleClick}
        target={target}
        {...props}
      >
        {children}
      </a>
    )
  }
)
