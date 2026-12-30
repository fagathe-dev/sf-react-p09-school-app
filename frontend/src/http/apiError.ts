/** Dictionnaire { champ: message } renvoyé par l'API en cas d'erreur de validation. */
export type ApiViolations = Record<string, string>;

export class ApiError extends Error {
  readonly status: number;
  readonly violations: ApiViolations;
  /** Code métier renvoyé par l'API (ex. `course_locked`, `cooldown_active`, `email_taken`). */
  readonly code: string | null;
  /** Champs complémentaires de la réponse (ex. `cooldownUntil`). */
  readonly extra: Record<string, unknown>;

  constructor(message: string, status: number, violations: ApiViolations = {}, code: string | null = null, extra: Record<string, unknown> = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.violations = violations;
    this.code = code;
    this.extra = extra;
  }
}

/**
 * Construit une `ApiError` à partir d'une réponse en échec. Formats gérés :
 * `{ message }`, `{ code, message, ...extra }`, `{ title, violations: { champ: message } }`.
 */
export const toApiError = (res: { status: number; data: unknown }, fallback: string): ApiError => {
  const data = res.data && typeof res.data === 'object' ? (res.data as Record<string, unknown>) : {};

  const violations: ApiViolations = {};
  if (data.violations && typeof data.violations === 'object') {
    for (const [field, msg] of Object.entries(data.violations as Record<string, unknown>)) {
      if (typeof msg === 'string') violations[field] = msg;
      else if (Array.isArray(msg) && typeof msg[0] === 'string') violations[field] = msg[0];
    }
  }

  let message = fallback;
  if (typeof data.message === 'string' && data.message) {
    message = data.message;
  } else if (Object.keys(violations).length > 0) {
    message = Object.values(violations).join(' ');
  } else if (res.status === 0 || res.status >= 500) {
    message = 'Le serveur ne répond pas correctement. Réessayez dans un instant.';
  }

  return new ApiError(message, res.status, violations, typeof data.code === 'string' ? data.code : null, data);
};

export const getErrorMessage = (err: unknown, fallback: string): string => (err instanceof Error && err.message ? err.message : fallback);

export const getErrorCode = (err: unknown): string | null => (err instanceof ApiError ? err.code : null);

export const getFieldErrors = (err: unknown): ApiViolations => (err instanceof ApiError ? err.violations : {});
