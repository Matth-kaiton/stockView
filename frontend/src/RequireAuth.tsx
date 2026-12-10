import type { ReactNode } from 'react'
import { Navigate } from 'react-router-dom'
import { ApiError, apiErrorMessage } from './api/client'
import { logout, useMe } from './auth'

export default function RequireAuth({ children, admin = false }: { children: ReactNode; admin?: boolean }) {
  const me = useMe()
  if (me.isPending) return <p>Chargement…</p>
  if (me.isError) {
    // rechargement complet : vide le cache react-query de la session précédente
    if (me.error instanceof ApiError && me.error.status === 401) {
      window.location.assign('/login')
      return null
    }
    return <p role="alert">{apiErrorMessage(me.error)}</p>
  }
  if (admin && !me.data.roles.includes('ROLE_ADMIN')) return <Navigate to="/products" replace />
  return (
    <>
      <header>
        <button type="button" onClick={() => void logout()}>Déconnexion</button>
      </header>
      {children}
    </>
  )
}
