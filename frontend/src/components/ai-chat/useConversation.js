import { useCallback, useEffect, useRef, useState } from 'react'
import api, { chatError } from './chatApi.js'

export default function useConversation({ enabled, id = null }) {
  const [data, setData] = useState({ thread: null, messages: [], criteria: {}, hasOlder: false })
  const [loading, setLoading] = useState(false), [olderBusy, setOlderBusy] = useState(false)
  const [error, setError] = useState(''), [pending, setPending] = useState(null), [sending, setSending] = useState(false)
  const [actionBusy, setActionBusy] = useState(false), [accessDenied, setAccessDenied] = useState(false)
  const denied = useRef(false)
  const latest = useRef(data), mounted = useRef(true), sendingRef = useRef(false), actionRef = useRef(null)
  const attempt = useRef(null), sendController = useRef(null), sendEpoch = useRef(0)
  const readRequest = useRef(false), confirmedRead = useRef(0)
  const base = id ? '/chat/manage/' + id : '/chat'
  const historyUrl = id ? base : base + '/conversation'
  useEffect(() => { mounted.current = true; return () => { mounted.current = false; sendController.current?.abort() } }, [])
  const revoke = useCallback(() => {
    if (!mounted.current) return
    denied.current = true; setAccessDenied(true)
    sendEpoch.current++; sendController.current?.abort(); sendingRef.current = false
    const empty = { thread: null, messages: [], criteria: {}, hasOlder: false }
    latest.current = empty; setData(empty); setPending(null); setSending(false)
  }, [])
  const accept = useCallback((snapshot, kind = 'new') => {
    if (!mounted.current || denied.current) return
    const previous = latest.current
    const fresh = !previous.thread || snapshot.thread.revision >= previous.thread.revision
    const merged = new Map(previous.messages.map(m => [m.id, m]))
    for (const message of snapshot.messages) if (fresh || !merged.has(message.id)) merged.set(message.id, message)
    if (fresh) for (const update of snapshot.deliveries || []) if (merged.has(update.id)) merged.set(update.id, { ...merged.get(update.id), delivery: update.delivery })
    const incoming = fresh ? { ...snapshot.thread,
      staff_read_id: Math.max(snapshot.thread.staff_read_id || 0, previous.thread?.staff_read_id || 0),
      customer_read_id: Math.max(snapshot.thread.customer_read_id || 0, previous.thread?.customer_read_id || 0),
    } : { ...previous.thread }
    if (incoming.staff_read_id >= incoming.last_message_id) { incoming.unread_count = 0; incoming.new_customer_message = false }
    const next = { thread: incoming, messages: [...merged.values()].sort((a,b) => a.id-b.id), criteria: fresh ? snapshot.criteria : previous.criteria,
      hasOlder: kind === 'initial' || kind === 'older' ? snapshot.has_older : previous.hasOlder }
    latest.current = next; setData(next)
  }, [])
  useEffect(() => {
    if (!enabled) return
    let stopped = false, timer
    const controller = new AbortController()
    const refresh = async initial => {
      if (initial) setLoading(true)
      try {
        if (initial || !document.hidden) {
          const after = latest.current.messages.at(-1)?.id
          const { data: result } = await api.get(historyUrl, { params: !initial && after ? { after } : {}, signal: controller.signal })
          if (stopped) return
          accept(result.data, initial ? 'initial' : 'new'); setError('')
        }
      } catch (failure) {
        if (stopped || failure.code === 'ERR_CANCELED') return
        setError(chatError(failure))
        if ([401,403,404].includes(failure.response?.status)) {
          revoke()
          return
        }
      } finally { if (!stopped) setLoading(false) }
      if (!stopped) timer = setTimeout(() => refresh(false), 5000)
    }
    refresh(true)
    return () => { stopped = true; clearTimeout(timer); controller.abort() }
  }, [enabled, historyUrl, accept, revoke])
  async function older() {
    if (olderBusy || !data.hasOlder) return
    setOlderBusy(true)
    try {
      const { data: result } = await api.get(historyUrl, { params: { before: latest.current.messages[0]?.id } })
      accept(result.data, 'older')
    } catch (failure) { if (mounted.current) { setError(chatError(failure)); if ([401,403,404].includes(failure.response?.status)) revoke() } }
    finally { if (mounted.current) setOlderBusy(false) }
  }
  async function send(text, clientId = null) {
    if (denied.current || sendingRef.current || !text.trim()) return
    const uuid = clientId || (attempt.current?.text === text ? attempt.current.id : crypto.randomUUID())
    attempt.current = { text, id: uuid }; sendingRef.current = true
    const epoch = ++sendEpoch.current
    const controller = new AbortController(); sendController.current = controller
    setPending({ text, client_id: uuid }); setSending(true); setError('')
    try {
      const { data: result } = await api.post(base + '/messages', { message: text, client_id: uuid }, { timeout: 45000, signal: controller.signal })
      if (!mounted.current || epoch !== sendEpoch.current) return
      accept(result.data)
      setPending(null); attempt.current = null
      if (result.data.send_error) setError(result.data.thread.mode !== 'AI' || result.data.messages.some(message => message.client_id === uuid && message.delivery === 'failed') ? '' : 'Mình chưa thể trả lời lúc này. Bạn muốn kết nối với nhân viên tư vấn HP không?')
    } catch (failure) {
      if (!mounted.current || controller.signal.aborted || epoch !== sendEpoch.current) return
      if ([401,403,404].includes(failure.response?.status)) { setError(chatError(failure)); revoke(); return }
      setError(failure.response?.status >= 500 || failure.response?.status === 429
        ? 'Mình chưa thể trả lời lúc này. Bạn muốn kết nối với nhân viên tư vấn HP không?' : chatError(failure))
      setPending({ text, client_id: uuid, failed: true })
    } finally {
      if (mounted.current && epoch === sendEpoch.current) { sendingRef.current = false; setSending(false) }
    }
  }
  async function action(actionName, staffId = null) {
    if (denied.current || actionBusy) return
    const signature = actionName + ':' + staffId
    if (actionRef.current?.signature !== signature) actionRef.current = { signature, id: crypto.randomUUID() }
    setActionBusy(true); setError('')
    try {
      const { data: result } = await api.post(base + '/action', { action: actionName, staff_id: staffId, client_id: actionRef.current.id })
      if (!mounted.current) return
      accept(result.data); actionRef.current = null
      // A handoff must free the composer immediately, even if an AI request is still in flight.
      sendEpoch.current++; sendController.current?.abort(); sendingRef.current = false; setSending(false); setPending(null); attempt.current = null
      return result.data
    } catch (failure) { if (mounted.current) { setError(chatError(failure)); if ([401,403,404].includes(failure.response?.status)) revoke() } }
    finally { if (mounted.current) setActionBusy(false) }
  }
  const markRead = useCallback(async through => {
    const key = id ? 'staff_read_id' : 'customer_read_id'
    const known = Math.max(confirmedRead.current, latest.current.thread?.[key] || 0)
    if (!through || through <= known || readRequest.current || document.hidden || !document.hasFocus() || denied.current) return
    readRequest.current = true
    try {
      const { data: result } = await api.post(base + '/read', { through })
      const acknowledged = result.data?.[key]
      if (!Number.isSafeInteger(acknowledged)) return
      if (!mounted.current || denied.current) return
      confirmedRead.current = Math.max(confirmedRead.current, acknowledged)
      const previous = latest.current
      if (!previous.thread || acknowledged <= (previous.thread[key] || 0)) return
      const thread = { ...previous.thread, [key]: Math.max(previous.thread[key] || 0, acknowledged) }
      // Only clear locally after acknowledgement and if no newer messages arrived meanwhile.
      if (acknowledged >= thread.last_message_id) {
        if (id) { thread.unread_count = 0; thread.new_customer_message = false }
        else thread.new_reply = false
      }
      latest.current = { ...previous, thread }; setData(latest.current)
    } catch { /* Keep unread state; a later visible snapshot retries the acknowledgement. */ }
    finally { readRequest.current = false }
  }, [base, id])
  return { ...data, loading, error, accessDenied, pending, sending, actionBusy, olderBusy, older, send, action, markRead }
}
