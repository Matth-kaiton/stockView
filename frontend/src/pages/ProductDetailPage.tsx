import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useLinkClickHandler, useParams } from 'react-router-dom'
import { Alert, Button, Card, Descriptions, Flex, Skeleton, Tag, Typography } from 'antd'
import { ArrowLeftOutlined, EditOutlined } from '@ant-design/icons'
import { apiErrorMessage, apiFetch } from '../api/client'
import { useIsAdmin } from '../auth'
import StockBadge from '../components/molecules/StockBadge'
import MovementForm, { type MovementValues } from '../components/organisms/MovementForm'
import MovementHistory from '../components/organisms/MovementHistory'
import type { Collection, Product, StockMovement } from '../types'

export default function ProductDetailPage() {
  const { id } = useParams()
  const editPath = `/products/${encodeURIComponent(id!)}/edit`
  const goEdit = useLinkClickHandler<HTMLElement>(editPath)
  const queryClient = useQueryClient()
  const admin = useIsAdmin()

  const product = useQuery({ queryKey: ['product', id], queryFn: () => apiFetch<Product>(`/products/${encodeURIComponent(id!)}`) })
  // shortcut: seule la 1re page (30 mouvements les plus récents) est chargée ; paginer au-delà.
  const movements = useQuery({
    queryKey: ['movements', id],
    queryFn: () => apiFetch<Collection<StockMovement>>(`/products/${encodeURIComponent(id!)}/stock_movements`),
  })

  const mutation = useMutation({
    mutationFn: ({ productIri, type, quantity, reason }: MovementValues & { productIri: string }) =>
      apiFetch('/stock_movements', {
        method: 'POST',
        body: JSON.stringify({ product: productIri, type, quantity, reason: reason || null }),
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['product', id] })
      queryClient.invalidateQueries({ queryKey: ['movements', id] })
      queryClient.invalidateQueries({ queryKey: ['products'] })
    },
  })

  if (product.isPending) return <Skeleton active />
  if (product.error) return <Alert type="error" showIcon title={apiErrorMessage(product.error)} />
  const p = product.data

  return (
    <Flex vertical gap="middle">
      <Link to="/products"><ArrowLeftOutlined /> Produits</Link>
      <Flex justify="space-between" align="center">
        <Typography.Title level={1} className="page-title">{p.name}</Typography.Title>
        {admin && <Button icon={<EditOutlined />} href={editPath} onClick={goEdit}>Modifier</Button>}
      </Flex>
      <Descriptions
        bordered
        column={{ xs: 1, md: 2 }}
        items={[
          { key: 'sku', label: 'SKU', children: p.sku },
          { key: 'category', label: 'Catégorie', children: p.category.name },
          { key: 'price', label: 'Prix', children: `${p.price} €` },
          { key: 'quantity', label: 'Quantité', children: <StockBadge product={p} /> },
          { key: 'threshold', label: "Seuil d'alerte", children: p.alertThreshold },
          { key: 'status', label: 'Statut', children: p.archived ? <Tag>Archivé</Tag> : <Tag color="processing">Actif</Tag> },
          { key: 'description', label: 'Description', children: p.description, span: 'filled' },
        ]}
      />

      <Card title="Mouvement de stock">
        {p.archived ? (
          <Alert type="info" showIcon title="Produit archivé" />
        ) : (
          <MovementForm
            admin={admin}
            onSubmit={(values) => mutation.mutateAsync({ ...values, productIri: p['@id'] })}
            pending={mutation.isPending}
            error={mutation.error}
          />
        )}
      </Card>

      <Card title="Historique">
        {movements.error ? (
          <Alert type="error" showIcon title={apiErrorMessage(movements.error)} />
        ) : (
          <MovementHistory movements={movements.data?.member} loading={movements.isPending} />
        )}
      </Card>
    </Flex>
  )
}
