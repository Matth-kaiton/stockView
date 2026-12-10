import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { Alert, Card, Flex, Skeleton, Typography } from 'antd'
import { ArrowLeftOutlined } from '@ant-design/icons'
import { apiErrorMessage, apiFetch } from '../api/client'
import ProductForm, { type ProductValues } from '../components/organisms/ProductForm'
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

  // Le formulaire n'est monté qu'une fois les données chargées : ses initialValues sont lus au montage.
  // isFetchedAfterMount : jamais de préremplissage depuis un cache périmé (il écraserait une modif plus récente).
  if ((id && !product.isFetchedAfterMount) || categories.isPending) return <Skeleton active />
  if (product.error) return <Alert type="error" showIcon title={apiErrorMessage(product.error)} />
  if (categories.error) return <Alert type="error" showIcon title={apiErrorMessage(categories.error)} />
  const p = product.data

  function onSubmit(v: ProductValues) {
    mutation.mutate({
      sku: v.sku,
      name: v.name,
      description: v.description || null,
      price: v.price.replace(',', '.'), // l'API attend un point décimal
      category: v.category,
      alertThreshold: v.alertThreshold,
      archived: v.archived, // case décochée → false (désarchivage)
    })
  }

  return (
    <Flex vertical gap="middle">
      <Link to={p ? `/products/${p.id}` : '/products'}><ArrowLeftOutlined /> Retour</Link>
      <Typography.Title level={1} className="page-title">{p ? `Modifier ${p.name}` : 'Nouveau produit'}</Typography.Title>
      <Card>
        <ProductForm product={p} categories={categories.data.member} onSubmit={onSubmit} pending={mutation.isPending} error={mutation.error} />
      </Card>
    </Flex>
  )
}
