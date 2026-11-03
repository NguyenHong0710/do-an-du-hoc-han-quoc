// Poll only while a server-side change is expected. Never infer a successful payment here.
export function paymentPollDelay(data, checkoutId) {
  if (!data?.san_sang || !data.enabled) return null
  const latest = (data.items || []).filter((n, i, all) => all.findIndex(x => x.dot === n.dot) === i)
  const pending = latest.filter(n => n.cho_webhook || n.can_doi_soat || n.trang_thai === 'CAN_KIEM_TRA'
    || (n.trang_thai === 'CHO_THANH_TOAN' && n.dot === data.dot_tiep && !data.ly_do_chua_mo && (n.co_the_thanh_toan !== false || data.cap_qr_moi === false)))
  if (!pending.length) return data.cac_dot?.some(n => n.trang_thai !== 'DA_THANH_TOAN') && data.co_the_ghi ? 60000 : null
  return data.cap_qr_moi !== false && pending.some(n => n.id === checkoutId && n.trang_thai === 'CHO_THANH_TOAN'
    && !n.can_doi_soat && !n.cho_webhook && n.co_the_thanh_toan !== false && !data.ly_do_chua_mo) ? 10000 : 30000
}

export function createPaymentPoller({ load, onData, onError, getCheckoutId,
  doc = document, win = window, now = Date.now, setTimer = setTimeout, clearTimer = clearTimeout }) {
  let timer, request, data, failures = 0, stopped = false, fatal = false, dirty = false, lastRead = -Infinity
  const visible = () => doc.visibilityState === 'visible'
  const clear = () => { clearTimer(timer); timer = undefined }
  const schedule = delay => {
    clear()
    if (!stopped && visible() && delay != null) timer = setTimer(refresh, delay)
  }
  const reschedule = () => {
    if (request) return
    schedule(fatal ? null : failures ? Math.min(15000 * 2 ** Math.min(failures - 1, 2), 60000) : paymentPollDelay(data, getCheckoutId()))
  }
  async function refresh() {
    clear()
    if (stopped || !visible() || request) return
    const controller = new AbortController()
    request = controller; dirty = false
    try {
      const result = await load(controller.signal)
      if (controller.signal.aborted || stopped) return
      data = result; failures = 0; fatal = false; lastRead = now()
      onData(result)
    } catch (error) {
      if (controller.signal.aborted || stopped) return
      failures++; fatal = [401, 403, 404].includes(error.response?.status); lastRead = now()
      onError(error)
    } finally {
      // An aborted response must not schedule work for a newer request.
      if (request === controller) {
        request = undefined
        if (dirty) schedule(100)
        else reschedule()
      }
    }
  }
  function reload() {
    if (stopped) return
    fatal = false
    // A write may finish while a GET is in flight. Read once more after it, without overlap.
    if (request) { dirty = true; return }
    schedule(100) // Coalesce the mutation event and its form's onSaved callback.
  }
  function visibilityChanged() {
    if (!visible()) {
      clear(); request?.abort(); request = undefined
    } else reload()
  }
  function focused() {
    if (visible() && !request && now() - lastRead >= 5000) reload()
  }
  doc.addEventListener('visibilitychange', visibilityChanged)
  win.addEventListener('focus', focused)
  refresh()
  return { reload, reschedule, stop() {
    stopped = true; clear(); request?.abort(); request = undefined
    doc.removeEventListener('visibilitychange', visibilityChanged)
    win.removeEventListener('focus', focused)
  } }
}
