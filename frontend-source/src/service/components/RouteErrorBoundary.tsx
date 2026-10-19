import { Component } from 'react'
import type { ErrorInfo, ReactNode } from 'react'
import { useLocation } from 'react-router-dom'
import { Button } from '@service/components/ui'

interface BoundaryProps {
  children: ReactNode
  /** Changes when the route changes, so moving to another screen clears the error. */
  resetKey?: string
}

interface BoundaryState {
  error: Error | null
  resetKey?: string
}

/**
 * Catches a render error in one screen.
 *
 * Without it React unmounts the whole app and the visitor gets a blank page.
 * With it the sidebar and header stay, the screen area says what happened, and
 * the error goes to the console for whoever is debugging.
 */
export class ErrorBoundary extends Component<BoundaryProps, BoundaryState> {
  state: BoundaryState = { error: null, resetKey: this.props.resetKey }

  static getDerivedStateFromError(error: Error): Partial<BoundaryState> {
    return { error }
  }

  static getDerivedStateFromProps(props: BoundaryProps, state: BoundaryState): Partial<BoundaryState> | null {
    if (props.resetKey !== state.resetKey) {
      return { error: null, resetKey: props.resetKey }
    }
    return null
  }

  componentDidCatch(error: Error, info: ErrorInfo) {
    console.error('[Siren] A screen failed to render.', error, info.componentStack)
  }

  render() {
    if (!this.state.error) {
      return this.props.children
    }

    return (
      <div role="alert" className="max-w-xl rounded-md border bg-card p-6" data-testid="route-error">
        <h1 className="text-xl font-semibold mb-2">Something went wrong</h1>
        <p className="text-sm text-muted-foreground mb-4">
          This page could not be shown. Reload to try again. If it keeps happening, contact support and tell them
          which page you were on.
        </p>
        <Button onClick={() => window.location.reload()}>Reload</Button>
      </div>
    )
  }
}

/** An error boundary that clears itself when the visitor moves to another route. */
export function RouteErrorBoundary({ children }: { children: ReactNode }) {
  const location = useLocation()

  return <ErrorBoundary resetKey={location.pathname}>{children}</ErrorBoundary>
}
