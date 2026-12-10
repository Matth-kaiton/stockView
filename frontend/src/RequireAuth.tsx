import type { ReactNode } from 'react'
import { Alert, Spin } from 'antd'
import { Navigate } from 'react-router-dom'
import { ApiError, apiErrorMessage } from './api/client'
import { logout, useMe } from './auth'
import AppLayout from './components/templates/AppLayout'

export default function RequireAuth({ children, admin = false }: { children: ReactNode; admin?: boolean }) {
  const me = useMe()
  if (me.isPending) return <Spin fullscreen description="Chargement…" />
  if (me.isError) {
    // rechargement complet : vide le cache react-query de la session précédente
    if (me.error instanceof ApiError && me.error.status === 401) {
      window.location.assign('/login')
      return null
    }
    return <Alert type="error" showIcon title={apiErrorMessage(me.error)} />
  }
  if (admin && !me.data.roles.includes('ROLE_ADMIN')) return <Navigate to="/products" replace />
  return <AppLayout me={me.data} onLogout={() => void logout()}>{children}</AppLayout>
}
