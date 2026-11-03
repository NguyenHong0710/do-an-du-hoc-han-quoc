import { invalidateTimeline } from './dossierTimeline.js'
const sourceChanged = 'ho-so:nguon-thay-doi'

// Successful document, registration and timeline writes refresh the matching dossier's panels.
// No document contents, credentials or personal data are broadcast.
export function notifyHoSoSourceChanged(config) {
  if (!['post', 'put', 'patch', 'delete'].includes(config.method?.toLowerCase())) return
  const match = config.url?.match(/^\/ho-so-du-hoc\/(\d+)\/(?:giay-to|giay-to-bo-sung|dang-ky-truong|buoc-02|tien-do|ghi-chu|hop-dong|thanh-toan)(?:\/|$)/)
  if (match) { invalidateTimeline(match[1]); window.dispatchEvent(new CustomEvent(sourceChanged, { detail: match[1] })) }
}

export function watchHoSoSources(hoSoId, refresh, { watchVisibility = true } = {}) {
  const changed = (event) => { if (event.detail === String(hoSoId)) { invalidateTimeline(hoSoId); refresh() } }
  let lastVisible = 0
  const visible = () => { if (document.visibilityState === 'visible' && Date.now() - lastVisible > 50) { lastVisible = Date.now(); invalidateTimeline(hoSoId); refresh() } }
  window.addEventListener(sourceChanged, changed)
  if (watchVisibility) {
    window.addEventListener('focus', visible)
    document.addEventListener('visibilitychange', visible)
  }
  return () => {
    window.removeEventListener(sourceChanged, changed)
    window.removeEventListener('focus', visible)
    document.removeEventListener('visibilitychange', visible)
  }
}
