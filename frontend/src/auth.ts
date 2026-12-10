const KEY = 'token'

export function getToken(): string | null {
  return localStorage.getItem(KEY)
}

export function setToken(token: string): void {
  localStorage.setItem(KEY, token)
}

export function clearToken(): void {
  localStorage.removeItem(KEY)
}

// Rôles lus dans le payload du JWT, pour adapter l'UI seulement : l'API reste juge des droits.
export function getRoles(): string[] {
  const token = getToken()
  if (!token) return []
  try {
    const payload: unknown = JSON.parse(atob(token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/')))
    const roles = (payload as { roles?: unknown }).roles
    return Array.isArray(roles) ? roles.filter((r): r is string => typeof r === 'string') : []
  } catch {
    return []
  }
}

export function isAdmin(): boolean {
  return getRoles().includes('ROLE_ADMIN')
}
