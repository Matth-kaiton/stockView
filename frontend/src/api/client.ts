export class ApiError extends Error {
  status: number
  body: unknown

  constructor(status: number, body: unknown) {
    super(`HTTP ${status}`)
    this.name = 'ApiError'
    this.status = status
    this.body = body
  }
}

export async function apiFetch<T>(path: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/ld+json')
  if (init.body != null && !headers.has('Content-Type')) headers.set('Content-Type', 'application/ld+json')

  const res = await fetch(import.meta.env.VITE_API_URL + path, { ...init, headers })

  // /login : identifiants refusés ; /me : RequireAuth gère la redirection
  if (res.status === 401 && path !== '/login' && path !== '/me') {
    window.location.assign('/login')
  }
  if (!res.ok) {
    const body: unknown = await res.json().catch(() => null)
    throw new ApiError(res.status, body)
  }
  if (res.status === 204) return undefined as T
  return res.json() as Promise<T>
}

export type Violation = { propertyPath: string; message: string }

type ErrorBody = {
  detail?: string
  violations?: Violation[]
}

function errorBody(error: unknown): ErrorBody {
  return error instanceof ApiError && error.body && typeof error.body === 'object' ? (error.body as ErrorBody) : {}
}

// Violations de validation (422) ; [] pour toute autre erreur.
export function violationsOf(error: unknown): Violation[] {
  const { violations } = errorBody(error)
  return Array.isArray(violations) ? violations : []
}

export function apiErrorMessage(error: unknown): string {
  const violations = violationsOf(error)
  if (violations.length > 0) return violations.map((v) => `${v.propertyPath}: ${v.message}`).join('\n')
  const { detail } = errorBody(error)
  if (typeof detail === 'string' && detail) return detail
  return 'Une erreur est survenue.'
}
