import axios from 'axios'
import { resolveApiBaseUrl } from './apiBaseUrl.js'

// Public recovery must not attach or clear an unrelated signed-in user's JWT.
const recovery = axios.create({
  baseURL: resolveApiBaseUrl(import.meta.env?.VITE_API_BASE_URL),
  timeout: 15000,
  headers: { Accept: 'application/json' },
  withCredentials: false,
})
export default recovery
