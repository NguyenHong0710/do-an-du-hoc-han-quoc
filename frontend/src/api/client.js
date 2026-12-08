import axios from 'axios'
import { createConcurrentGet } from './concurrentGet.js'
import { resolveApiBaseUrl } from './apiBaseUrl.js'
import { AUTH_EXPIRED, clearToken, getToken } from './session.js'
import { notifyHoSoSourceChanged } from './hoSoEvents.js'

const api = axios.create({
  baseURL: resolveApiBaseUrl(import.meta.env?.VITE_API_BASE_URL),
  timeout: 15000,
  headers: { Accept: 'application/json' },
  withCredentials: false,
})

export const readConcurrent = createConcurrentGet(api, () => getToken() || 'anonymous')
const isWrite = config => !['get', 'head', 'options'].includes((config?.method || 'get').toLowerCase())

api.interceptors.request.use((config) => {
  if (config.hpReadIsCurrent && !config.hpReadIsCurrent()) throw new axios.CanceledError('Session changed')
  if (isWrite(config)) readConcurrent.invalidate()
  const token = getToken()
  if (token && config.url !== '/login') config.headers.Authorization = `Bearer ${token}`
  return config
})

api.interceptors.response.use((response) => {
  if (isWrite(response.config)) readConcurrent.invalidate()
  notifyHoSoSourceChanged(response.config)
  return response
}, (error) => {
  if (isWrite(error.config)) readConcurrent.invalidate()
  const token = getToken()
  // Không xóa phiên mới nếu response 401 thuộc về token cũ.
  if (error.response?.status === 401 && token && error.config?.headers?.Authorization === `Bearer ${token}`) {
    clearToken()
    window.dispatchEvent(new Event(AUTH_EXPIRED))
  }
  return Promise.reject(error)
})

export default api
