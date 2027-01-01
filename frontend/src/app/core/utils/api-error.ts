/**
 * Extracts a displayable message from an HttpErrorResponse produced by the API.
 * Validation responses use `{ message, errors: { field: [messages] } }`; the
 * first field message is preferred because it is more specific than the
 * generic "Validation failed." summary.
 */
export function apiErrorMessage(error: unknown, fallback: string): string {
  const body = (error as { error?: unknown } | null)?.error;
  if (body && typeof body === 'object') {
    const record = body as { message?: unknown; errors?: unknown };
    const errors = record.errors;
    if (errors && typeof errors === 'object' && !Array.isArray(errors)) {
      for (const value of Object.values(errors as Record<string, unknown>)) {
        if (Array.isArray(value)) {
          const first = value.find((item) => typeof item === 'string' && item.trim() !== '');
          if (typeof first === 'string') {
            return first;
          }
        } else if (typeof value === 'string' && value.trim() !== '') {
          return value;
        }
      }
    }
    if (typeof record.message === 'string' && record.message.trim() !== '') {
      return record.message;
    }
  }
  return fallback;
}

/**
 * Maps a 422 validation response to `field -> first message` for inline form
 * errors. Returns an empty map when the response has no field errors.
 */
export function apiFieldErrors(error: unknown): Record<string, string> {
  const body = (error as { error?: unknown } | null)?.error;
  if (!body || typeof body !== 'object') {
    return {};
  }
  const errors = (body as { errors?: unknown }).errors;
  if (!errors || typeof errors !== 'object' || Array.isArray(errors)) {
    return {};
  }
  const result: Record<string, string> = {};
  for (const [field, value] of Object.entries(errors as Record<string, unknown>)) {
    if (Array.isArray(value)) {
      const first = value.find((item) => typeof item === 'string' && item.trim() !== '');
      if (typeof first === 'string') {
        result[field] = first;
      }
    } else if (typeof value === 'string' && value.trim() !== '') {
      result[field] = value;
    }
  }
  return result;
}
