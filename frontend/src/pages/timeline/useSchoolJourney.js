import { useSyncExternalStore } from 'react'
import api from '../../api/client.js'
import { getToken } from '../../api/session.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'

const stores = new Map()
function storeFor(id) {
  const key = String(id) + ':' + (getToken() || 'anonymous')
  if (stores.has(key)) return stores.get(key)
  let snapshot = { data: null, error: '', loading: true }, loadedAt = 0, generation = 0, pending, stop
  const listeners = new Set()
  const publish = next => { snapshot = next; listeners.forEach(listener => listener()) }
  const refresh = (force = false) => {
    if (pending && !force) return pending
    const request = ++generation
    publish({ ...snapshot, loading: true, error: '' })
    const job = api.get(`/ho-so-du-hoc/${id}/dang-ky-truong/quy-trinh`).then(response => {
      if (request === generation) { loadedAt = Date.now(); publish({ data: response.data.data, error: '', loading: false }) }
    }).catch(error => {
      if (request === generation) publish({ ...snapshot, loading: false, error: error.response?.data?.message || 'Không tải được thông tin trường. Vui lòng thử lại.' })
    }).finally(() => { if (request === generation) pending = null })
    pending = job
    return job
  }
  const store = {
    getSnapshot: () => snapshot,
    refresh,
    subscribe(listener) {
      listeners.add(listener)
      if (listeners.size === 1) {
        stop = watchHoSoSources(id, () => refresh(true))
        if (!snapshot.data || Date.now() - loadedAt > 30000) refresh()
      }
      return () => { listeners.delete(listener); if (!listeners.size) { stop?.(); stop = null } }
    },
  }
  stores.set(key, store)
  return store
}

// Every stage reads the same dossier snapshot; a successful write invalidates it once.
export function useSchoolJourney(id) {
  const store = storeFor(id)
  return { ...useSyncExternalStore(store.subscribe, store.getSnapshot), refresh: store.refresh }
}
