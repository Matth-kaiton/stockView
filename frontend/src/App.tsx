import { Navigate, Route, Routes } from 'react-router-dom'
import RequireAuth from './RequireAuth'
import LoginPage from './pages/LoginPage'
import ProductsPage from './pages/ProductsPage'
import ProductDetailPage from './pages/ProductDetailPage'
import ProductFormPage from './pages/ProductFormPage'
import CategoriesPage from './pages/CategoriesPage'

function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/products" element={<RequireAuth><ProductsPage /></RequireAuth>} />
      <Route path="/products/new" element={<RequireAuth admin><ProductFormPage key="new" /></RequireAuth>} />
      <Route path="/products/:id" element={<RequireAuth><ProductDetailPage /></RequireAuth>} />
      <Route path="/products/:id/edit" element={<RequireAuth admin><ProductFormPage key="edit" /></RequireAuth>} />
      <Route path="/categories" element={<RequireAuth admin><CategoriesPage /></RequireAuth>} />
      <Route path="*" element={<Navigate to="/products" replace />} />
    </Routes>
  )
}

export default App
