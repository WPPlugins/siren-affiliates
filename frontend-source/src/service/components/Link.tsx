import { forwardRef } from 'react'
import { Link as RouterLink, type LinkProps as RouterLinkProps } from 'react-router-dom'
import { usePlatform } from '@service/contexts/platform'
import { WordPressLink } from '@platform/wordpress/WordPressLink'

type LinkProps = RouterLinkProps

/**
 * Platform-aware Link component.
 *
 * - In WordPress: Uses WordPressLink which generates proper admin URLs for new tab navigation
 * - In web/dev: Uses standard React Router Link
 *
 * Usage is identical to React Router's Link component.
 */
export const Link = forwardRef<HTMLAnchorElement, LinkProps>(function Link(props, ref) {
  const { isWordPress } = usePlatform()

  if (isWordPress) {
    const { to, replace, children, ...rest } = props
    return (
      <WordPressLink
        ref={ref}
        to={typeof to === 'string' ? to : to.pathname || '/'}
        replace={replace}
        {...rest}
      >
        {children}
      </WordPressLink>
    )
  }

  return <RouterLink ref={ref} {...props} />
})

