import { Navigate, Route, Routes } from 'react-router-dom'
import RequireAuth from './RequireAuth'
import LoginPage from './pages/LoginPage'
import ProductsPage from './pages/ProductsPage'
import ProductDetailPage from './pages/ProductDetailPage'

function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/products" element={<RequireAuth><ProductsPage /></RequireAuth>} />
      <Route path="/products/:id" element={<RequireAuth><ProductDetailPage /></RequireAuth>} />
      <Route path="*" element={<Navigate to="/products" replace />} />
    </Routes>
  )
}

export default App
