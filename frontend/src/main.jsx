import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import 'bootstrap/dist/css/bootstrap.min.css'
import AuthProvider from './components/AuthProvider.jsx'
import './index.css'
import App from './App.jsx'
import AppRoutes from './routes/AppRoutes.jsx'

function mount() {
  createRoot(document.getElementById('root')).render(
    <StrictMode>
      <BrowserRouter>
        <AuthProvider><App /></AuthProvider>
      </BrowserRouter>
    </StrictMode>,
  )
}

// Only the initial route is fetched; React still surfaces import errors on render.
AppRoutes.preload(window.location).then(mount, mount)
