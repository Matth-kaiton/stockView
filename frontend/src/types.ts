export type Collection<T> = { member: T[]; totalItems: number }

export type Category = { '@id': string; id: number; name: string }

export type Product = {
  '@id': string
  id: number
  sku: string
  name: string
  description: string | null
  price: string
  quantity: number
  alertThreshold: number
  archived: boolean
  category: Category
  createdAt: string
  updatedAt: string
}

export type MovementType = 'IN' | 'OUT' | 'ADJUSTMENT'

export type StockMovement = {
  '@id': string
  id: number
  type: MovementType
  quantity: number
  delta: number
  reason?: string | null // absent de la réponse quand il est nul
  createdAt: string
  user: { email: string }
}
