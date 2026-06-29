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

// Helper to get error message for a specific field
export function getFieldError(
  errors: ValidationError[],
  field: string
): string | undefined {
  return errors.find((e) => e.field === field)?.message
}
