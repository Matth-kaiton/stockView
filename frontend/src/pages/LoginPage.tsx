import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { Card, Flex, Typography } from 'antd'
import { ApiError, apiErrorMessage, apiFetch } from '../api/client'
import LoginForm, { type Credentials } from '../components/organisms/LoginForm'

export default function LoginPage() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState(false)

  async function onSubmit({ email, password }: Credentials) {
    setError(null)
    setPending(true)
    try {
      await apiFetch('/login', {
        method: 'POST',
        body: JSON.stringify({ email, password }),
        headers: { 'Content-Type': 'application/json' },
      })
      // reset plutôt qu'invalidate : un /me en erreur (401) resté en cache renverrait aussitôt vers /login
      await queryClient.resetQueries({ queryKey: ['me'] })
      navigate('/products')
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) {
        // Le blocage après 5 échecs (login_throttling) répond aussi 401 : on le reconnaît à son message.
        const throttled = String((err.body as { message?: unknown } | null)?.message ?? '').startsWith('Too many')
        setError(throttled ? 'Trop de tentatives, réessayez dans 1 minute.' : 'Identifiants invalides')
      } else {
        setError(apiErrorMessage(err))
      }
    } finally {
      setPending(false)
    }
  }

  return (
    <Flex justify="center" align="center" className="login-page">
      <Card className="login-card">
        <Typography.Title level={1}>Connexion</Typography.Title>
        <LoginForm onSubmit={(v) => void onSubmit(v)} pending={pending} error={error} />
      </Card>
    </Flex>
  )
}
