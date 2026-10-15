const sourceChanged = 'ho-so:nguon-thay-doi'

// A successful source mutation invalidates only the matching dossier Timeline.
// No document contents, credentials or personal data are broadcast.
export function notifyHoSoSourceChanged(config) {
  if (!['post', 'put', 'patch', 'delete'].includes(config.method?.toLowerCase())) return
  const match = config.url?.match(/^\/ho-so-du-hoc\/(\d+)\/(?:giay-to|dang-ky-truong)(?:\/|$)/)
  if (match) window.dispatchEvent(new CustomEvent(sourceChanged, { detail: match[1] }))
}

export function watchHoSoSources(hoSoId, refresh) {
  const changed = (event) => { if (event.detail === String(hoSoId)) refresh() }
  const visible = () => { if (document.visibilityState === 'visible') refresh() }
  window.addEventListener(sourceChanged, changed)
  window.addEventListener('focus', visible)
  document.addEventListener('visibilitychange', visible)
  return () => {
    window.removeEventListener(sourceChanged, changed)
    window.removeEventListener('focus', visible)
    document.removeEventListener('visibilitychange', visible)
  }
}
