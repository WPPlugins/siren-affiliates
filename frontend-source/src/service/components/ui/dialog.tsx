import * as React from 'react'
import * as DialogPrimitive from '@radix-ui/react-dialog'
import { X } from 'lucide-react'

import { cn } from '@service/components/lib/utils'
import { PhoneFrame, PhoneHistory, PhoneTitle, useInPhoneBar, usePhoneOverlay } from './phoneOverlay'

const Dialog = DialogPrimitive.Root

const DialogTrigger = DialogPrimitive.Trigger

const DialogPortal = DialogPrimitive.Portal

const DialogClose = DialogPrimitive.Close

const DialogOverlay = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Overlay>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Overlay
    ref={ref}
    className={cn(
      'fixed inset-0 z-[999999] bg-black/80 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0',
      className
    )}
    {...props}
  />
))
DialogOverlay.displayName = DialogPrimitive.Overlay.displayName

/**
 * The part of the page the person can see. When something on a page is wider
 * than the phone, the browser widens the layout and the screen shows only a
 * slice of it, so a dialog centred on the layout lands partly off screen.
 * This returns the visible slice in that case, and null when the visible
 * area matches the layout, which is the normal case.
 */
function visibleSlice(): { left: number; width: number } | null {
  if (typeof window === 'undefined' || !window.visualViewport) return null
  const { offsetLeft, width } = window.visualViewport
  if (!width || width >= window.innerWidth - 1) return null
  return { left: offsetLeft, width }
}

function useVisibleSlice() {
  const [slice, setSlice] = React.useState(visibleSlice)
  React.useEffect(() => {
    const viewport = window.visualViewport
    if (!viewport) return
    const update = () => setSlice(visibleSlice())
    update()
    viewport.addEventListener('resize', update)
    viewport.addEventListener('scroll', update)
    return () => {
      viewport.removeEventListener('resize', update)
      viewport.removeEventListener('scroll', update)
    }
  }, [])
  return slice
}

const PHONE_DIALOG =
  'fixed inset-0 z-[999999] flex min-w-0 h-dvh w-full max-w-none flex-col overflow-hidden border-0 bg-background p-0 shadow-none duration-200 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=open]:slide-in-from-right data-[state=closed]:slide-out-to-right'

type DialogContentProps = React.ComponentPropsWithoutRef<typeof DialogPrimitive.Content> & {
  /** On a phone inside the portal, push a history entry so back closes the dialog. Default true. */
  phoneHistory?: boolean
  /** Leaves out the corner Close button, for a dialog that asks for one of its own buttons. Default false. */
  hideClose?: boolean
}

const DialogContent = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Content>,
  DialogContentProps
>(({ className, children, style, phoneHistory = true, hideClose = false, ...props }, ref) => {
  const slice = useVisibleSlice()
  const phone = usePhoneOverlay()
  const backRef = React.useRef<HTMLButtonElement>(null)
  const keepOnScreen = slice && !phone
    ? { left: slice.left + slice.width / 2, width: slice.width - 32, maxWidth: slice.width - 32 }
    : undefined
  return (
  <DialogPortal>
    <DialogOverlay />
    <DialogPrimitive.Content
      ref={ref}
      style={{ ...keepOnScreen, ...style }}
      className={phone ? PHONE_DIALOG : cn('fixed left-[50%] top-[50%] z-[999999] grid min-w-0 w-[calc(100%-2rem)] max-w-lg max-h-[calc(100dvh-2rem)] overflow-y-auto translate-x-[-50%] translate-y-[-50%] gap-4 rounded-lg border bg-background p-4 shadow-lg duration-200 sm:w-full sm:p-6 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[state=closed]:slide-out-to-left-1/2 data-[state=closed]:slide-out-to-top-[48%] data-[state=open]:slide-in-from-left-1/2 data-[state=open]:slide-in-from-top-[48%] sm:rounded-lg', className)}
      {...props}
    >
      {phone ? (
        <>
          {phoneHistory && <PhoneHistory closeRef={backRef} />}
          <PhoneFrame backRef={backRef} className={cn('grid content-start', className)}>
            {children}
          </PhoneFrame>
        </>
      ) : (
        <>
          {children}
          {!hideClose && (
            <DialogPrimitive.Close className="absolute right-2 top-2 flex h-8 w-8 items-center justify-center rounded-md opacity-70 ring-offset-background transition-opacity hover:opacity-100 focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 disabled:pointer-events-none data-[state=open]:bg-accent data-[state=open]:text-muted-foreground">
              <X className="h-4 w-4" />
              <span className="sr-only">Close</span>
            </DialogPrimitive.Close>
          )}
        </>
      )}
    </DialogPrimitive.Content>
  </DialogPortal>
  )
})
DialogContent.displayName = DialogPrimitive.Content.displayName

/**
 * Below `sm` the header centres its title. The title then keeps the close
 * button's room on both sides, so it stays centred and wraps before the
 * button.
 */
const DialogHeader = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      'flex flex-col space-y-1.5 text-center sm:text-left max-sm:[&>h2]:px-8',
      className
    )}
    {...props}
  />
)
DialogHeader.displayName = 'DialogHeader'

const DialogFooter = ({
  className,
  ...props
}: React.HTMLAttributes<HTMLDivElement>) => (
  <div
    className={cn(
      'flex flex-col-reverse sm:flex-row sm:justify-end sm:space-x-2',
      className
    )}
    {...props}
  />
)
DialogFooter.displayName = 'DialogFooter'

/**
 * Below `sm` the title keeps 32 px on its right free for the close button in
 * the corner, which reaches 40 px in, past the dialog's padding. A long word
 * wraps rather than running under it. In a phone's bar there is no corner
 * button, and the title truncates.
 */
const DialogTitle = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Title>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Title>
>(({ className, ...props }, ref) => {
  const inBar = useInPhoneBar()
  return (
    <PhoneTitle>
      <DialogPrimitive.Title
        ref={ref}
        className={cn(
          'text-lg font-semibold leading-none tracking-tight break-words',
          !inBar && 'max-sm:pr-8',
          className,
          inBar && 'truncate'
        )}
        {...props}
      />
    </PhoneTitle>
  )
})
DialogTitle.displayName = DialogPrimitive.Title.displayName

const DialogDescription = React.forwardRef<
  React.ElementRef<typeof DialogPrimitive.Description>,
  React.ComponentPropsWithoutRef<typeof DialogPrimitive.Description>
>(({ className, ...props }, ref) => (
  <DialogPrimitive.Description
    ref={ref}
    className={cn('text-sm text-muted-foreground', className)}
    {...props}
  />
))
DialogDescription.displayName = DialogPrimitive.Description.displayName

export {
  Dialog,
  DialogPortal,
  DialogOverlay,
  DialogTrigger,
  DialogClose,
  DialogContent,
  DialogHeader,
  DialogFooter,
  DialogTitle,
  DialogDescription,
}
