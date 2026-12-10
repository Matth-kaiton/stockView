import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from 'react-router-dom'
import { apiErrorMessage, apiFetch } from '../api/client'
import { isAdmin } from '../auth'
import { formatMovement, stockLevel } from '../stock'
import type { Collection, MovementType, Product, StockMovement } from '../types'

export default function ProductDetailPage() {
  const { id } = useParams()
  const queryClient = useQueryClient()
  const admin = isAdmin()
  const [type, setType] = useState<MovementType>('IN')
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')

  const product = useQuery({ queryKey: ['product', id], queryFn: () => apiFetch<Product>(`/products/${encodeURIComponent(id!)}`) })
  // shortcut: seule la 1re page (30 mouvements les plus récents) est chargée ; paginer au-delà.
  const movements = useQuery({
    queryKey: ['movements', id],
    queryFn: () => apiFetch<Collection<StockMovement>>(`/products/${encodeURIComponent(id!)}/stock_movements`),
  })

  const mutation = useMutation({
    mutationFn: (productIri: string) =>
      apiFetch('/stock_movements', {
        method: 'POST',
        body: JSON.stringify({ product: productIri, type, quantity: Number(quantity), reason: reason || null }),
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['product', id] })
      queryClient.invalidateQueries({ queryKey: ['movements', id] })
      queryClient.invalidateQueries({ queryKey: ['products'] })
      setType('IN')
      setQuantity('')
      setReason('')
    },
  })

  if (product.isPending) return <p>Chargement…</p>
  if (product.error) return <p role="alert">{apiErrorMessage(product.error)}</p>
  const p = product.data
  const adjustment = type === 'ADJUSTMENT'

  function onSubmit(e: FormEvent) {
    e.preventDefault()
    mutation.mutate(p['@id'])
  }

  return (
    <main>
      <p><Link to="/products">← Produits</Link></p>
      <h1>{p.name}</h1>
      {admin && <p><Link to={`/products/${p.id}/edit`}>Modifier</Link></p>}
      <dl>
        <dt>SKU</dt><dd>{p.sku}</dd>
        <dt>Description</dt><dd>{p.description}</dd>
        <dt>Prix</dt><dd>{p.price} €</dd>
        <dt>Catégorie</dt><dd>{p.category.name}</dd>
        <dt>Quantité</dt><dd className={`stock-${stockLevel(p)}`}>{p.quantity}</dd>
        <dt>Seuil d'alerte</dt><dd>{p.alertThreshold}</dd>
        <dt>Statut</dt><dd>{p.archived ? 'Archivé' : 'Actif'}</dd>
      </dl>

      <h2>Mouvement de stock</h2>
      {p.archived ? (
        <p>Produit archivé</p>
      ) : (
        <form onSubmit={onSubmit}>
          <p>
            <label htmlFor="type">Type</label>{' '}
            <select id="type" value={type} onChange={(e) => setType(e.target.value as MovementType)}>
              <option value="IN">Entrée</option>
              <option value="OUT">Sortie</option>
              {admin && <option value="ADJUSTMENT">Ajustement</option>}
            </select>
          </p>
          <p>
            <label htmlFor="quantity">{adjustment ? 'Quantité réelle' : 'Quantité'}</label>{' '}
            <input id="quantity" type="number" min={adjustment ? 0 : 1} step={1} required value={quantity} onChange={(e) => setQuantity(e.target.value)} />
          </p>
          <p>
            <label htmlFor="reason">Motif</label>{' '}
            <input id="reason" required={adjustment} value={reason} onChange={(e) => setReason(e.target.value)} />
          </p>
          {mutation.error && <p role="alert" style={{ whiteSpace: 'pre-line' }}>{apiErrorMessage(mutation.error)}</p>}
          <button type="submit" disabled={mutation.isPending}>Enregistrer</button>
        </form>
      )}

      <h2>Historique</h2>
      {movements.isPending ? (
        <p>Chargement…</p>
      ) : movements.error ? (
        <p role="alert">{apiErrorMessage(movements.error)}</p>
      ) : (
        <table>
          <thead>
            <tr><th>Date</th><th>Mouvement</th><th>Motif</th><th>Utilisateur</th></tr>
          </thead>
          <tbody>
            {movements.data.member.map((m) => (
              <tr key={m.id}>
                <td>{new Date(m.createdAt).toLocaleString('fr-FR')}</td>
                <td>{formatMovement(m)}</td>
                <td>{m.reason}</td>
                <td>{m.user.email}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </main>
  )
}
