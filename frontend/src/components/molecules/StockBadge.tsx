import { Flex, Tag } from 'antd'
import { stockLevel, type StockLevel } from '../../stock'
import type { Product } from '../../types'

const COLOR: Record<StockLevel, string> = { out: 'error', low: 'warning', ok: 'success' }
// le niveau est aussi écrit : la couleur seule ne suffit pas (accessibilité)
const LABEL: Record<StockLevel, string> = { out: 'rupture', low: 'stock bas', ok: 'en stock' }

// Niveau à gauche, quantité à droite en chiffres tabulaires.
export default function StockBadge({ product }: { product: Pick<Product, 'quantity' | 'alertThreshold'> }) {
  const level = stockLevel(product)
  return (
    <Flex justify="space-between" align="center" gap="small">
      <Tag color={COLOR[level]}>{LABEL[level]}</Tag>
      <span className="quantity">{product.quantity}</span>
    </Flex>
  )
}
