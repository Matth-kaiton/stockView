import { useState, type FormEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { ApiError, apiErrorMessage, apiFetch } from '../api/client'

export default function LoginPage() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState(false)

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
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
    <main>
      <h1>Connexion</h1>
      <form onSubmit={onSubmit}>
        <p>
          <label htmlFor="email">Email</label>{' '}
          <input id="email" type="email" autoComplete="username" required value={email} onChange={(e) => setEmail(e.target.value)} />
        </p>
        <p>
          <label htmlFor="password">Mot de passe</label>{' '}
          <input id="password" type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} />
        </p>
        {error && <p role="alert">{error}</p>}
        <button type="submit" disabled={pending}>Se connecter</button>
      </form>
    </main>
  )
}
