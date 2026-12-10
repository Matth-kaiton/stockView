import { clearToken, getToken } from '../auth'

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
  const token = getToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  if (init.body != null && !headers.has('Content-Type')) headers.set('Content-Type', 'application/ld+json')

  const res = await fetch(import.meta.env.VITE_API_URL + path, { ...init, headers })

  if (res.status === 401 && path !== '/login') {
    clearToken()
    window.location.assign('/login')
  }
  if (!res.ok) {
    const body: unknown = await res.json().catch(() => null)
    throw new ApiError(res.status, body)
  }
  if (res.status === 204) return undefined as T
  return res.json() as Promise<T>
}

type ErrorBody = {
  detail?: string
  violations?: { propertyPath: string; message: string }[]
}

export function apiErrorMessage(error: unknown): string {
  if (error instanceof ApiError && error.body && typeof error.body === 'object') {
    const { violations, detail } = error.body as ErrorBody
    if (Array.isArray(violations) && violations.length > 0) {
      return violations.map((v) => `${v.propertyPath}: ${v.message}`).join('\n')
    }
    if (typeof detail === 'string' && detail) return detail
  }
  return 'Une erreur est survenue.'
}
