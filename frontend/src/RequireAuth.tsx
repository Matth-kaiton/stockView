import type { ReactNode } from 'react'
import { Navigate } from 'react-router-dom'
import { clearToken, getToken, isAdmin } from './auth'

function logout() {
  clearToken()
  // rechargement complet : vide aussi le cache react-query du compte précédent
  window.location.assign('/login')
}

export default function RequireAuth({ children, admin = false }: { children: ReactNode; admin?: boolean }) {
  if (!getToken()) return <Navigate to="/login" replace />
  if (admin && !isAdmin()) return <Navigate to="/products" replace />
  return (
    <>
      <header>
        <button type="button" onClick={logout}>Déconnexion</button>
      </header>
      {children}
    </>
  )
}
