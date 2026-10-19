export interface ValidationError {
  field: string
  message: string
}

export interface ValidationResult {
  valid: boolean
  errors: ValidationError[]
}

export type ValidationRule<T> = {
  field: keyof T
  validate: (value: unknown, data: T) => string | null
}

export function validate<T extends object>(
  data: T,
  rules: ValidationRule<T>[]
): ValidationResult {
  const errors: ValidationError[] = []

  for (const rule of rules) {
    const value = data[rule.field]
    const error = rule.validate(value, data)
    if (error) {
      errors.push({ field: String(rule.field), message: error })
    }
  }

  return {
    valid: errors.length === 0,
    errors,
  }
}

// Common validators
export const required = (message = 'This field is required') => {
  return (value: unknown): string | null => {
    if (value === undefined || value === null || value === '') {
      return message
    }
    return null
  }
}

export const minLength = (min: number, message?: string) => {
  return (value: unknown): string | null => {
    if (typeof value === 'string' && value.length < min) {
      return message || `Must be at least ${min} characters`
    }
    return null
  }
}

export const maxLength = (max: number, message?: string) => {
  return (value: unknown): string | null => {
    if (typeof value === 'string' && value.length > max) {
      return message || `Must be no more than ${max} characters`
    }
    return null
  }
}

export const min = (minVal: number, message?: string) => {
  return (value: unknown): string | null => {
    if (typeof value === 'number' && value < minVal) {
      return message || `Must be at least ${minVal}`
    }
    return null
  }
}

export const max = (maxVal: number, message?: string) => {
  return (value: unknown): string | null => {
    if (typeof value === 'number' && value > maxVal) {
      return message || `Must be no more than ${maxVal}`
    }
    return null
  }
}

export const pattern = (regex: RegExp, message: string) => {
  return (value: unknown): string | null => {
    if (typeof value === 'string' && !regex.test(value)) {
      return message
    }
    return null
  }
}

/**
 * Limits the API enforces on the fields these forms send. The forms check
 * them first so a person sees the problem beside the field instead of an
 * error from the server after saving. Keep them in step with
 * docs/api/validation-limits.md.
 */
export const API_LIMITS = {
  /** Length of name and description columns. */
  TEXT_LENGTH: 255,
  /** Largest money amount, in major units. */
  MAX_MONEY_MAJOR: 999999999.99,
  /** Smallest commission rate a program may have, in percent. */
  MIN_PERCENT: 0.01,
  /** Largest percentage. Above it a program pays more than the sale brought in. */
  MAX_PERCENT: 100,
  /** Longest period, in days: ten years. */
  MAX_DAYS: 3650,
} as const

/** A number from min to max. A missing value passes: pair it with required() when it must be set. */
export const numberInRange = (minVal: number, maxVal: number, message: string) => {
  return (value: unknown): string | null => {
    if (value === undefined || value === null || value === '') {
      return null
    }
    if (typeof value !== 'number' || !Number.isFinite(value) || value < minVal || value > maxVal) {
      return message
    }
    return null
  }
}

/** A whole number from min to max. A missing value passes. */
export const wholeNumberInRange = (minVal: number, maxVal: number, message: string) => {
  return (value: unknown): string | null => {
    if (value === undefined || value === null || value === '') {
      return null
    }
    if (typeof value !== 'number' || !Number.isInteger(value) || value < minVal || value > maxVal) {
      return message
    }
    return null
  }
}

/** Whether a number has no more than the given count of decimal places. */
export function hasAtMostDecimals(value: number, decimals: number): boolean {
  const scaled = value * 10 ** decimals

  return Math.abs(scaled - Math.round(scaled)) < 1e-6
}

// Helper to get error message for a specific field
export function getFieldError(
  errors: ValidationError[],
  field: string
): string | undefined {
  return errors.find((e) => e.field === field)?.message
}
