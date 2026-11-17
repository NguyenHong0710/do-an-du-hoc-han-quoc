import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import ChatIcon from './ChatIcon.jsx'
import chatApi, { chatError } from './chatApi.js'

export default function ChatHandoff({ onNavigate, requested = false, hideTrigger = false, onToggle, criteria = {} }) {
  const expanded = requested
  const [name, setName] = useState(''), [phone, setPhone] = useState(''), [content, setContent] = useState('')
  const [consent, setConsent] = useState(false), [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState(''), [sent, setSent] = useState(false)
  const attempt = useRef(null), active = useRef(true), sending = useRef(false), heading = useRef(null)
  useEffect(() => { active.current = true; return () => { active.current = false } }, [])
  useEffect(() => {
    if (!requested) return
    const timer = setTimeout(() => {
      const target = heading.current
      const area = target?.closest('.hp-ai-conversation')
      if (area) area.scrollTop += target.getBoundingClientRect().top - area.getBoundingClientRect().top - 12
    }, 0)
    return () => clearTimeout(timer)
  }, [requested])
  async function submit(event) {
    event.preventDefault()
    if (!consent || sending.current || sent) return
    const fingerprint = JSON.stringify([name.trim(), phone.trim(), content.trim()])
    if (!attempt.current || attempt.current.fingerprint !== fingerprint) {
      attempt.current = { id: crypto.randomUUID(), fingerprint }
    }
    sending.current = true; setBusy(true); setNotice('')
    try {
      const { data } = await chatApi.post('/public/ai/consultations', {
        name: name.trim(), phone: phone.trim(), content: content.trim(),
        consent: true, submission_id: attempt.current.id,
      })
      if (active.current) {
        setSent(true); setNotice(data.message)
        setName(''); setPhone(''); setContent(''); setConsent(false)
        attempt.current = null
      }
    } catch (error) { if (active.current) setNotice(chatError(error)) }
    finally { sending.current = false; if (active.current) setBusy(false) }
  }
  const summary = [criteria.gpa !== undefined ? 'GPA ' + criteria.gpa + (criteria.scale ? '/' + criteria.scale : '') : '', criteria.region, criteria.system, criteria.topik !== undefined ? 'TOPIK ' + criteria.topik : ''].filter(Boolean).join(' · ')
  return <div className="hp-ai-handoff" hidden={!expanded && hideTrigger}>
    {!expanded && !hideTrigger && <button className="hp-ai-handoff-open" type="button" onClick={() => onToggle(true)}><ChatIcon name="person"/>Kết nối nhân viên HP<ChatIcon name="arrow"/></button>}
    {expanded && <div className="hp-ai-contact">
      <h3 ref={heading} tabIndex={-1}>Nhờ HP tư vấn thêm</h3>
      {!sent && <>
        <p>Thông tin được gửi riêng đến HP, không chuyển đến Gemini.</p>
        {summary && <p className="hp-ai-contact-summary">Bạn đang quan tâm: {summary}</p>}
        <form onSubmit={submit}>
          <label>Họ và tên<input name="hp-contact-name" autoComplete="name" value={name} onChange={e => setName(e.target.value)} required minLength={2} maxLength={150} disabled={busy}/></label>
          <label>Số điện thoại<input name="hp-contact-phone" autoComplete="tel" type="tel" inputMode="tel" value={phone} onChange={e => setPhone(e.target.value)} required maxLength={20} disabled={busy}/></label>
          <label>Nội dung cần tư vấn<textarea name="hp-contact-content" rows={3} value={content} onChange={e => setContent(e.target.value)} placeholder="Nhu cầu, trường hoặc chương trình bạn quan tâm…" required minLength={10} maxLength={2000} disabled={busy}/></label>
          <label className="hp-ai-consent"><input type="checkbox" checked={consent} onChange={e => setConsent(e.target.checked)} disabled={busy}/>Tôi đồng ý gửi thông tin này để nhân viên HP liên hệ tư vấn.</label>
          <div className="hp-ai-contact-actions"><button type="submit" disabled={!consent || busy}>{busy ? 'Đang gửi…' : 'Xác nhận gửi yêu cầu'}</button><button type="button" disabled={busy} onClick={() => { onToggle(false); setName(''); setPhone(''); setContent(''); setConsent(false); setNotice(''); attempt.current = null }}>Hủy</button></div>
        </form>
      </>}
      {notice && <p className={sent ? 'hp-ai-contact-success' : 'hp-ai-contact-error'} role="status">{notice}</p>}
      <Link to="/lien-he" onClick={onNavigate}>Xem thông tin liên hệ HP</Link>
    </div>}
  </div>
}
