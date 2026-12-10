import type { MovementType, Product, StockMovement } from './types'

export type StockLevel = 'out' | 'low' | 'ok'

export function stockLevel(p: Pick<Product, 'quantity' | 'alertThreshold'>): StockLevel {
  if (p.quantity === 0) return 'out'
  if (p.quantity < p.alertThreshold) return 'low'
  return 'ok'
}

const LABELS: Record<MovementType, string> = { IN: 'Entrée', OUT: 'Sortie', ADJUSTMENT: 'Ajustement' }

export function formatMovement(m: Pick<StockMovement, 'type' | 'delta'>): string {
  const sign = m.delta > 0 ? '+' : m.delta < 0 ? '−' : '±'
  return `${LABELS[m.type]} ${sign}${Math.abs(m.delta)}`
}
