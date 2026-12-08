const CHANNEL_NAME = 'hp:auth:v1'
const LOCK_PREFIX = 'hp:auth-presence:v1:'
const RECOVERY_BLOCKED_KEY = 'hp:recovery-blocked'

const TAB_ID_KEY = 'hp:auth-tab-id'
const TAB_LOCK_PREFIX = 'hp:auth-tab:v1:'
const TAB_CLAIM = Symbol.for('hp:auth-tab-claim')

// A newly opened tab may inherit a copy of sessionStorage. Keep one lock per
// live document so only the copied tab discards the inherited JWT.
export function claimTabIdentity() {
  if (globalThis[TAB_CLAIM]) return globalThis[TAB_CLAIM]
  globalThis[TAB_CLAIM] = (async () => {
    let id
    try { id = sessionStorage.getItem(TAB_ID_KEY) } catch { /* Storage bị chặn. */ }
    let cloned = Boolean(window.opener && !id)
    if (!navigator.locks?.request) {
      return { consumeClone: () => { const value = cloned; cloned = false; return value } }
    }
    const acquire = candidateId => new Promise(resolve => {
      navigator.locks.request(TAB_LOCK_PREFIX + candidateId, { ifAvailable: true }, lock => {
        if (!lock) { resolve(false); return }
        resolve(true)
        return new Promise(() => {}) // Browser releases this lock when the document closes.
      }).catch(() => resolve(false))
    })
    if (!id) {
      id = crypto.randomUUID()
      try { sessionStorage.setItem(TAB_ID_KEY, id) } catch { /* Storage bị chặn. */ }
    }
    if (!await acquire(id)) {
      cloned = true
      id = crypto.randomUUID()
      try { sessionStorage.setItem(TAB_ID_KEY, id) } catch { /* Storage bị chặn. */ }
      await acquire(id)
    }
    return { consumeClone: () => { const value = cloned; cloned = false; return value } }
  })()
  return globalThis[TAB_CLAIM]
}

export function openSessionChannel() {
  try { return typeof BroadcastChannel === 'function' ? new BroadcastChannel(CHANNEL_NAME) : null } catch { return null }
}

export function roleForPath(pathname) {
  if (/^\/admin(?:\/|$)/.test(pathname)) return 'ADMIN'
  if (/^\/staff(?:\/|$)/.test(pathname)) return 'STAFF'
  if (/^\/hoc-sinh(?:\/|$)/.test(pathname)) return 'STUDENT'
  return null
}

export function recoveryBlocked() {
  try { return window.sessionStorage.getItem(RECOVERY_BLOCKED_KEY) === '1' } catch { return false }
}

export function blockRecovery() {
  try { window.sessionStorage.setItem(RECOVERY_BLOCKED_KEY, '1') } catch { /* Storage bị chặn. */ }
}

export function allowRecovery() {
  try { window.sessionStorage.removeItem(RECOVERY_BLOCKED_KEY) } catch { /* Storage bị chặn. */ }
}

export function accountKey(user) { return `${user.role}:${user.id}` }

// Shared browser locks reveal which accounts have live tabs, without storing JWTs.
export function holdAccountPresence(user) {
  if (!globalThis.navigator?.locks?.request) return () => {}
  let release, closed = false
  navigator.locks.request(LOCK_PREFIX + accountKey(user), { mode: 'shared' },
    () => new Promise(resolve => { if (closed) resolve(); else release = resolve })).catch(() => {})
  return () => { closed = true; release?.() }
}

export async function activeAccountKeys(role) {
  if (!globalThis.navigator?.locks?.query) return new Set()
  try {
    const { held } = await navigator.locks.query()
    return new Set(held.map(lock => lock.name).filter(name => name.startsWith(LOCK_PREFIX))
      .map(name => name.slice(LOCK_PREFIX.length)).filter(key => !role || key.startsWith(role + ':')))
  } catch { return new Set() }
}

// Multiple tabs of one account are fine; different accounts must not be guessed.
export function unambiguousCandidates(candidates, role) {
  const matching = candidates.filter(candidate => candidate?.token && candidate?.user?.id
    && (!role || candidate.user.role === role))
  const accounts = new Set(matching.map(candidate => accountKey(candidate.user)))
  return accounts.size === 1 ? matching : []
}
