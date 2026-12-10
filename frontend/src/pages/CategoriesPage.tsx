import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { apiErrorMessage, apiFetch } from '../api/client'
import type { Category, Collection } from '../types'

export default function CategoriesPage() {
  const queryClient = useQueryClient()
  const [name, setName] = useState('')
  const [editing, setEditing] = useState<{ id: number; name: string } | null>(null)

  // shortcut: seules les 30 premières catégories sont chargées ; paginer au-delà.
  const categories = useQuery({ queryKey: ['categories'], queryFn: () => apiFetch<Collection<Category>>('/categories') })

  const create = useMutation({
    mutationFn: () => apiFetch('/categories', { method: 'POST', body: JSON.stringify({ name }) }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['categories'] })
      setName('')
    },
  })

  const rename = useMutation({
    mutationFn: (c: { id: number; name: string }) =>
      apiFetch(`/categories/${c.id}`, {
        method: 'PATCH',
        body: JSON.stringify({ name: c.name }),
        headers: { 'Content-Type': 'application/merge-patch+json' },
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['categories'] })
      setEditing(null)
    },
  })

  function onCreate(e: FormEvent) {
    e.preventDefault()
    create.mutate()
  }

  function onRename(e: FormEvent) {
    e.preventDefault()
    if (editing) rename.mutate(editing)
  }

  function startEditing(c: Category) {
    rename.reset()
    setEditing({ id: c.id, name: c.name })
  }

  return (
    <main>
      <p><Link to="/products">← Produits</Link></p>
      <h1>Catégories</h1>

      <form onSubmit={onCreate}>
        <label htmlFor="new-category">Nouvelle catégorie</label>{' '}
        <input id="new-category" required value={name} onChange={(e) => setName(e.target.value)} />{' '}
        <button type="submit" disabled={create.isPending}>Ajouter</button>
        {create.error && <p role="alert" style={{ whiteSpace: 'pre-line' }}>{apiErrorMessage(create.error)}</p>}
      </form>

      {categories.isPending ? (
        <p>Chargement…</p>
      ) : categories.error ? (
        <p role="alert">{apiErrorMessage(categories.error)}</p>
      ) : (
        <ul>
          {categories.data.member.map((c) => (
            <li key={c.id}>
              {editing?.id === c.id ? (
                <form onSubmit={onRename}>
                  <label htmlFor={`category-${c.id}`}>Nouveau nom</label>{' '}
                  <input id={`category-${c.id}`} required value={editing.name} onChange={(e) => setEditing({ ...editing, name: e.target.value })} />{' '}
                  <button type="submit" disabled={rename.isPending}>Enregistrer</button>{' '}
                  <button type="button" onClick={() => setEditing(null)}>Annuler</button>
                  {rename.error && <p role="alert" style={{ whiteSpace: 'pre-line' }}>{apiErrorMessage(rename.error)}</p>}
                </form>
              ) : (
                <>
                  {c.name}{' '}
                  <button type="button" onClick={() => startEditing(c)}>Renommer</button>
                </>
              )}
            </li>
          ))}
        </ul>
      )}
    </main>
  )
}
