import type { ReactNode } from 'react'
import { Button, Layout, Menu, Space, Typography } from 'antd'
import { LogoutOutlined, UserOutlined } from '@ant-design/icons'
import { Link, useLocation } from 'react-router-dom'
import type { Me } from '../../auth'

type Props = { me: Me; onLogout: () => void; children: ReactNode }

export default function AppLayout({ me, onLogout, children }: Props) {
  const { pathname } = useLocation()
  const admin = me.roles.includes('ROLE_ADMIN')
  const items = [
    { key: '/products', label: <Link to="/products">Produits</Link> },
    ...(admin ? [{ key: '/categories', label: <Link to="/categories">Catégories</Link> }] : []),
  ]
  const selected = items.filter((i) => pathname.startsWith(i.key)).map((i) => i.key)

  return (
    <Layout className="app-layout">
      <Layout.Header className="app-header">
        <Typography.Text strong className="app-brand">stockView</Typography.Text>
        <Menu mode="horizontal" selectedKeys={selected} items={items} className="app-menu" />
        <Space>
          <Typography.Text type="secondary"><UserOutlined /> {me.email}</Typography.Text>
          <Button icon={<LogoutOutlined />} onClick={onLogout}>Déconnexion</Button>
        </Space>
      </Layout.Header>
      <Layout.Content className="app-content">{children}</Layout.Content>
    </Layout>
  )
}
