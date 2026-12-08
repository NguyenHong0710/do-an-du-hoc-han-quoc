// Share only overlapping GETs. Completed responses are never retained.
export function createConcurrentGet(client, identity = () => '') {
  const pending = new Map()
  let lastIdentity, identityGeneration = 0
  function read(url, { params = {}, signal } = {}) {
    const owner = identity()
    if (owner !== lastIdentity) { pending.clear(); lastIdentity = owner; identityGeneration++ }
    if (signal?.aborted) return Promise.reject(new DOMException('Request cancelled', 'AbortError'))
    const key = JSON.stringify([owner, url, Object.entries(params).sort(([a], [b]) => a.localeCompare(b))])
    let entry = pending.get(key)
    if (!entry) {
      const controller = new AbortController()
      entry = { controller, consumers: new Set() }
      const generation = identityGeneration
      const isCurrent = () => identity() === owner && generation === identityGeneration
      const requireCurrent = () => { if (!isCurrent()) throw new DOMException('Session changed', 'AbortError') }
      entry.promise = Promise.resolve().then(() => {
        requireCurrent()
        return client.get(url, { params, signal: controller.signal, hpReadIsCurrent: isCurrent })
      }).then(response => { requireCurrent(); return response }).finally(() => {
        if (pending.get(key) === entry) pending.delete(key)
      })
      pending.set(key, entry)
    }
    return new Promise((resolve, reject) => {
      const consumer = {}; entry.consumers.add(consumer)
      let done = false
      function finish(callback, value) {
        if (done) return
        done = true; signal?.removeEventListener('abort', cancel); entry.consumers.delete(consumer)
        callback(value)
      }
      function cancel() {
        finish(reject, new DOMException('Request cancelled', 'AbortError'))
        // StrictMode may immediately replace a subscriber during effect cleanup.
        queueMicrotask(() => {
          if (!entry.consumers.size) {
            if (pending.get(key) === entry) pending.delete(key)
            entry.controller.abort()
          }
        })
      }
      signal?.addEventListener('abort', cancel, { once: true })
      entry.promise.then(value => finish(resolve, value), error => finish(reject, error))
    })
  }
  read.invalidate = () => pending.clear()
  return read
}
