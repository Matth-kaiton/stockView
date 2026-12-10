import type { FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { apiErrorMessage, apiFetch } from '../api/client'
import type { Category, Collection, Product } from '../types'

// Création si pas d'id dans l'URL (/products/new), édition sinon (/products/:id/edit).
export default function ProductFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()

  const product = useQuery({ queryKey: ['product', id], queryFn: () => apiFetch<Product>(`/products/${encodeURIComponent(id!)}`), enabled: id !== undefined })
  // shortcut: seules les 30 premières catégories sont chargées ; paginer au-delà.
  const categories = useQuery({ queryKey: ['categories'], queryFn: () => apiFetch<Collection<Category>>('/categories') })

  const mutation = useMutation({
    mutationFn: (body: object) =>
      id
        ? apiFetch<Product>(`/products/${encodeURIComponent(id)}`, {
            method: 'PATCH',
            body: JSON.stringify(body),
            headers: { 'Content-Type': 'application/merge-patch+json' },
          })
        : apiFetch<Product>('/products', { method: 'POST', body: JSON.stringify(body) }),
    onSuccess: (saved) => {
      queryClient.invalidateQueries({ queryKey: ['products'] })
      if (id) queryClient.invalidateQueries({ queryKey: ['product', id] })
      navigate(`/products/${saved.id}`)
    },
  })

  // Le formulaire n'est monté qu'une fois les données chargées : les defaultValue sont lus au montage.
  // isFetchedAfterMount : jamais de préremplissage depuis un cache périmé (il écraserait une modif plus récente).
  if ((id && !product.isFetchedAfterMount) || categories.isPending) return <p>Chargement…</p>
  if (product.error) return <p role="alert">{apiErrorMessage(product.error)}</p>
  if (categories.error) return <p role="alert">{apiErrorMessage(categories.error)}</p>
  const p = product.data

  function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const f = new FormData(e.currentTarget)
    mutation.mutate({
      sku: f.get('sku'),
      name: f.get('name'),
      description: f.get('description') || null,
      price: String(f.get('price')).replace(',', '.'), // l'API attend un point décimal
      category: f.get('category'),
      alertThreshold: Number(f.get('alertThreshold')),
      archived: f.get('archived') === 'on', // case décochée : absente du FormData → false (désarchivage)
    })
  }

  return (
    <main>
      <p><Link to={p ? `/products/${p.id}` : '/products'}>← Retour</Link></p>
      <h1>{p ? `Modifier ${p.name}` : 'Nouveau produit'}</h1>
      <form onSubmit={onSubmit}>
        <p>
          <label htmlFor="sku">SKU</label>{' '}
          <input id="sku" name="sku" required defaultValue={p?.sku} />
        </p>
        <p>
          <label htmlFor="name">Nom</label>{' '}
          <input id="name" name="name" required defaultValue={p?.name} />
        </p>
        <p>
          <label htmlFor="description">Description</label>{' '}
          <textarea id="description" name="description" defaultValue={p?.description ?? ''} />
        </p>
        <p>
          <label htmlFor="price">Prix (€)</label>{' '}
          <input id="price" name="price" inputMode="decimal" required defaultValue={p?.price} />
        </p>
        <p>
          <label htmlFor="category">Catégorie</label>{' '}
          <select id="category" name="category" required defaultValue={p?.category['@id'] ?? ''}>
            <option value="" disabled>Choisir…</option>
            {categories.data.member.map((c) => (
              <option key={c.id} value={c['@id']}>{c.name}</option>
            ))}
          </select>
        </p>
        <p>
          <label htmlFor="alertThreshold">Seuil d'alerte</label>{' '}
          <input id="alertThreshold" name="alertThreshold" type="number" min={0} step={1} required defaultValue={p?.alertThreshold ?? 0} />
        </p>
        <p>
          <label>
            <input type="checkbox" name="archived" defaultChecked={p?.archived ?? false} /> Archivé
          </label>
        </p>
        {mutation.error && <p role="alert" style={{ whiteSpace: 'pre-line' }}>{apiErrorMessage(mutation.error)}</p>}
        <button type="submit" disabled={mutation.isPending}>Enregistrer</button>
      </form>
    </main>
  )
}
