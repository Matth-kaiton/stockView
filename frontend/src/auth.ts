import { useQuery } from '@tanstack/react-query'
import { apiFetch } from './api/client'

export type Me = { email: string; roles: string[] }

// Le JWT est dans un cookie HttpOnly, illisible ici : l'utilisateur courant vient de /api/me.
export function useMe() {
  return useQuery({ queryKey: ['me'], queryFn: () => apiFetch<Me>('/me') })
}

// Pour adapter l'UI seulement : l'API reste juge des droits.
export function useIsAdmin(): boolean {
  return useMe().data?.roles.includes('ROLE_ADMIN') ?? false
}

export async function logout(): Promise<void> {
  await apiFetch('/logout', { method: 'POST' }).catch(() => {})
  // rechargement complet : vide aussi le cache react-query du compte précédent
  window.location.assign('/login')
}
