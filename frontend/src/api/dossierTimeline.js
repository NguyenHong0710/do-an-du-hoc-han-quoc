import api from './client.js'
import { getToken } from './session.js'

const snapshots = new Map()
export function invalidateTimeline(id) { snapshots.delete(String(id) + ':' + (getToken() || 'anonymous')) }
// Overview and documents consume the same snapshot; tab changes do not refetch it.
export function loadDossierTimeline(id, signal) {
  const key = String(id) + ':' + (getToken() || 'anonymous'), now = Date.now()
  let cached = snapshots.get(key)
  if (!cached || (!cached.pending && now - cached.loadedAt > 30000)) {
    cached = { pending: true, loadedAt: now }
    cached.promise = api.get(`/ho-so-du-hoc/${id}/tien-do`).then(response => {
      cached.pending = false; cached.loadedAt = Date.now(); return response
    }).catch(error => { if (snapshots.get(key) === cached) snapshots.delete(key); throw error })
    snapshots.set(key, cached)
  }
  return cached.promise.then(response => {
    if (signal?.aborted) throw new DOMException('Request cancelled', 'AbortError')
    return response
  })
}
