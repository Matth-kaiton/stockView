import { Table } from 'antd'
import type { TableColumnsType } from 'antd'
import { formatMovement } from '../../stock'
import type { StockMovement } from '../../types'

const columns: TableColumnsType<StockMovement> = [
  { title: 'Date', key: 'date', render: (_, m) => new Date(m.createdAt).toLocaleString('fr-FR') },
  { title: 'Mouvement', key: 'movement', render: (_, m) => formatMovement(m) },
  { title: 'Motif', dataIndex: 'reason' },
  { title: 'Utilisateur', key: 'user', render: (_, m) => m.user.email },
]

export default function MovementHistory({ movements, loading }: { movements: StockMovement[] | undefined; loading: boolean }) {
  return <Table<StockMovement> rowKey="id" size="small" columns={columns} dataSource={movements} loading={loading} pagination={false} />
}
