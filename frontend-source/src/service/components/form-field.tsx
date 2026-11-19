import * as React from 'react'
import { Label } from '@service/components/ui'
import { cn } from '@service/components/lib/utils'

interface FormFieldProps {
  label: React.ReactNode
  htmlFor?: string
  error?: string
  required?: boolean
  description?: React.ReactNode
  className?: string
  children: React.ReactNode
}

export function FormField({
  label,
  htmlFor,
  error,
  required,
  description,
  className,
  children,
}: FormFieldProps) {
  return (
    <div className={cn('space-y-2', className)}>
      <Label htmlFor={htmlFor} className={cn(error && 'text-red-700 dark:text-red-400')}>
        {label}
        {/* The mark is visual. The control's own name stays "Email", not "Email *". */}
        {required && <span className="text-destructive ml-1" aria-hidden="true">*</span>}
      </Label>
      {children}
      {description && !error && (
        <p id={htmlFor ? `${htmlFor}-description` : undefined} className="text-sm text-muted-foreground">
          {description}
        </p>
      )}
      {/* role="alert" so a screen reader reads the message when a submit attempt puts it there. */}
      {error && (
        <p id={htmlFor ? `${htmlFor}-error` : undefined} role="alert" className="text-sm text-red-700 dark:text-red-400">
          {error}
        </p>
      )}
    </div>
  )
}
