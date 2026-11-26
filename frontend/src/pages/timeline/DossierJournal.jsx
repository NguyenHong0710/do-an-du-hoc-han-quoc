import { useEffect, useId, useState } from 'react'
import api from '../../api/client.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { useAuth } from '../../components/AuthContext.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import DocumentIcon from '../documents/DocumentIcon.jsx'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import { groupJournalEvents, journalGroups } from './dossierJournal.js'
import './dossier-journal.css'

export default function DossierJournal({ hoSoId }) {
  const auth = useAuth()
  return <Journal key={`${hoSoId}-${auth?.user?.id}-${auth?.user?.role}`} hoSoId={hoSoId}/>
}

function Journal({ hoSoId }) {
  const [result, setResult] = useState(null), [page, setPage] = useState(1), [revision, setRevision] = useState(0), [error, setError] = useState('')
  const [loading, setLoading] = useState(true), [query, setQuery] = useState(''), [group, setGroup] = useState('all')
  const id = useId()
  useEffect(() => watchHoSoSources(hoSoId, () => setRevision(value => value + 1)), [hoSoId])
  useEffect(() => {
    const controller = new AbortController()
    setLoading(true); setError(''); setResult(null)
    api.get(`/ho-so-du-hoc/${hoSoId}/nhat-ky`, { params: { page }, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) { setResult(data.data); setLoading(false) }
    }).catch(() => { if (!controller.signal.aborted) { setError('Chưa tải được nhật ký hồ sơ.'); setLoading(false) } })
    return () => controller.abort()
  }, [hoSoId, page, revision])
  const { days, count } = groupJournalEvents(result?.items || [], query, group)
  const filtered = query.trim() || group !== 'all'
  const multiplePages = result?.pagination?.last_page > 1
  return <section className="hp-journal" aria-label="Nhật ký hồ sơ">
    <header className="hp-journal-heading"><div><span className="hp-journal-heading-icon"><DocumentIcon name="paper"/></span><h2>Nhật ký hồ sơ</h2></div><span className="hp-journal-order">Mới nhất trước</span></header>
    <div className="hp-journal-toolbar">
      <label className="hp-journal-search" htmlFor={`${id}-search`}><span>Tìm kiếm hoạt động</span><input id={`${id}-search`} type="search" value={query} onChange={event => setQuery(event.target.value)} placeholder="Nội dung, giấy tờ, người thực hiện…" aria-describedby={`${id}-scope`}/></label>
      <label htmlFor={`${id}-group`}><span>Nhóm nghiệp vụ</span><select id={`${id}-group`} value={group} onChange={event => setGroup(event.target.value)} aria-describedby={`${id}-scope`}>{journalGroups.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
    </div>
    <p id={`${id}-scope`} className="hp-journal-scope">{multiplePages ? `Tìm kiếm và bộ lọc chỉ áp dụng cho trang ${result.pagination.current_page}/${result.pagination.last_page}. Chuyển trang bên dưới để tìm trong các hoạt động khác.` : 'Tìm theo nội dung, đối tượng, người thực hiện hoặc ghi chú trong các hoạt động đang xem.'}</p>
    {error ? <div className="hp-journal-state hp-journal-error" role="alert"><p>{error}</p><button type="button" className="btn btn-outline-primary" onClick={() => setRevision(value => value + 1)}>Tải lại</button></div>
      : loading ? <div className="hp-journal-state" role="status"><DocumentIcon name="refresh"/><p>Đang tải nhật ký…</p></div>
        : <>
          <div className="hp-journal-result" role="status"><span>{filtered ? `${count}/${result.items.length} hoạt động trên trang phù hợp` : `${count} hoạt động${multiplePages ? ' trên trang này' : ''}`}</span>{filtered && <button type="button" className="hp-journal-reset" onClick={() => { setQuery(''); setGroup('all') }}>Xóa bộ lọc</button>}</div>
          {!count ? <div className="hp-journal-state"><DocumentIcon name="paper"/><p>{result.items.length ? 'Không có hoạt động phù hợp trên trang này.' : 'Chưa có hoạt động được ghi nhận.'}</p>{filtered && multiplePages && <small>Thử đổi từ khóa, nhóm nghiệp vụ hoặc chuyển trang.</small>}</div>
            : <div className="hp-journal-days">{days.map(([day, events]) => <section className="hp-journal-day" key={day} aria-label={`Ngày ${day}`}><h3>{day}<span>{events.length} hoạt động</span></h3><ul className="hp-journal-events">{events.map(event => <JournalEvent key={event.key} event={event}/>)}</ul></section>)}</div>}
          <RegistrationPagination pagination={result.pagination} onPage={setPage} disabled={loading}/>
        </>}
  </section>
}

function JournalEvent({ event }) {
  const document = ['document', 'contract'].includes(event.source)
  const icon = { stage: 'overview', registration: 'school', payment: 'content', note: 'chat' }[event.source] || 'folder'
  return <li className="hp-journal-event">
    <span className={`hp-journal-event-icon hp-journal-${event.tone}`}>{document ? <DocumentIcon name={event.source === 'contract' ? 'paper' : 'document'}/> : <AdminIcon name={icon}/>}</span>
    <article><div className="hp-journal-event-heading"><h4>{event.title}</h4><time dateTime={event.created_at || undefined}>{event.time}</time></div>
      {event.subject && <p className="hp-journal-subject">{event.subject}</p>}
      <p className="hp-journal-actor"><AdminIcon name="staff"/><span>{event.nguoi_thuc_hien}</span></p>
      {!!event.notes.length && <details className="hp-journal-notes"><summary>Xem ghi chú</summary>{event.notes.map((note, index) => <p key={index}>{note}</p>)}</details>}
    </article>
  </li>
}
