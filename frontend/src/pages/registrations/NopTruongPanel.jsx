import ScanVersionFiles from '../documents/ScanVersionFiles.jsx'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { loiDangKy, thoiDiem } from './dangKyTruong.js'
import { RegistrationPagination } from './DangKyTruongPanel.jsx'
import { useGiayToFiles } from '../documents/useGiayToFiles.js'
import { GiayToPreview } from '../documents/fileGiayTo.jsx'
import { AdmissionNotice } from './ProgramIdentity.jsx'
import { outsideAdmissionSchedule } from './programPresentation.js'

const feedbackLabels = { CHAP_NHAN: 'Trường chấp nhận giấy tờ', YEU_CAU_BO_SUNG: 'Trường yêu cầu bổ sung', TU_CHOI: 'Trường từ chối giấy tờ' }
const timestamp = (value) => `${new Date(value).toISOString().slice(0, 19)}+00:00`

export default function NopTruongPanel({ base, editable, onSaved }) {
  const [review, setReview] = useState(null)
  const [history, setHistory] = useState(null)
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  const [error, setError] = useState('')
  const [selected, setSelected] = useState(null)
  const [busy, setBusy] = useState(false)
  const [stale, setStale] = useState(false)
  const [date, setDate] = useState('')
  const [note, setNote] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [scheduleConfirmed, setScheduleConfirmed] = useState(false)
  const [scheduleChanged, setScheduleChanged] = useState(false)
  const outside = outsideAdmissionSchedule(review?.lich_tuyen_sinh) || scheduleChanged
  const submitting = useRef(false)
  const pendingRequest = useRef(null)
  const url = `${base}/lan-nop`
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([api.get(`${url}/ra-soat`, { signal: controller.signal }), api.get(url, { params: { page: query.page }, signal: controller.signal })])
      .then(([check, list]) => { if (!controller.signal.aborted) { setReview(check.data.data); setHistory(list.data.data) } })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [url, query])
  function reload(page = query.page) {
    setReview(null); setHistory(null); setError(''); setStale(false); setConfirmed(false); setSelected(null)
    setScheduleConfirmed(false); setScheduleChanged(false)
    pendingRequest.current = null
    setQuery((old) => ({ page, revision: old.revision + 1 }))
  }
  async function submit(event) {
    event.preventDefault()
    if (submitting.current || stale || !confirmed || !review?.du_dieu_kien) return
    if (outside && (!scheduleConfirmed || !note.trim())) { setError('Cần xác nhận nộp ngoài lịch và nhập lý do.'); return }
    if (!window.confirm('Xác nhận hồ sơ đã thực sự được gửi cho trường tại thời điểm đã nhập? Thao tác này lưu bằng chứng và không thể sửa/xóa lần nộp.')) return
    submitting.current = true; setBusy(true); setError('')
    try {
      pendingRequest.current ??= { loai: review.loai, ma_ra_soat: review.ma_ra_soat, ma_chong_trung: crypto.randomUUID(), nop_luc: timestamp(date), xac_nhan_nop_thuc_te: true, ghi_chu_noi_bo: note.trim() || null, ...(outside ? { xac_nhan_ngoai_lich: scheduleConfirmed } : {}) }
      const { data } = await api.post(url, pendingRequest.current, { timeout: 120000 })
      onSaved(data.message)
    } catch (failure) {
      if (failure.response?.data?.errors?.xac_nhan_ngoai_lich) { setScheduleChanged(true); setScheduleConfirmed(false) }
      setError(failure.response?.status === 409 ? '409 — Dữ liệu đã thay đổi hoặc không còn đủ điều kiện. Hãy tải lại và rà soát lại.' : loiDangKy(failure))
      setStale(failure.response?.status !== 422)
      if (failure.response?.status === 422) pendingRequest.current = null
    } finally { submitting.current = false; setBusy(false) }
  }
  return <section className="dk-subpanel mt-3" aria-label="Nộp hồ sơ cho trường">
    <div className="dk-heading dk-actions"><h3>Kiểm tra điều kiện và nộp hồ sơ</h3><button className="btn btn-outline-primary btn-sm" disabled={busy} onClick={() => reload()}>Rà soát / tải lại lịch sử</button></div>
    <p className="text-muted">Đủ giấy tờ không có nghĩa đã nộp. Chỉ xác nhận sau khi hồ sơ thực sự được gửi cho trường.</p>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {stale && <p className="alert alert-warning">Kiểm tra lịch sử sau khi tải lại trước khi gửi yêu cầu mới; lần nộp có thể đã được ghi nhận nếu kết nối bị gián đoạn.</p>}
    {!review || !history ? <p role="status">{error ? 'Chưa tải được thông tin. Hãy thử tải lại.' : 'Đang rà soát…'}</p> : <>
      <p className={`alert ${review.du_dieu_kien ? 'alert-success' : 'alert-warning'}`}>{review.du_dieu_kien ? 'Đủ điều kiện để xác nhận lần nộp thực tế.' : 'Chưa đủ điều kiện xác nhận lần nộp.'}</p>
      <ul>{review.dieu_kien.map((check) => <li key={check.ma} className={check.dat ? 'text-success' : 'text-danger'}>{check.dat ? 'Đạt' : 'Chưa đạt'} — {check.ly_do}</li>)}</ul>
      {review.yeu_cau.map((doc) => <details key={doc.id} className="mb-2"><summary>{doc.ma_yeu_cau} · {doc.ten_yeu_cau} — {doc.du_dieu_kien ? 'Đạt' : 'Chưa đạt'}</summary><ul>{doc.dieu_kien.map((check) => <li key={check.ma} className={check.dat ? 'text-success' : 'text-danger'}>{check.dat ? 'Đạt' : 'Chưa đạt'} — {check.ly_do}</li>)}</ul></details>)}
      {editable && <form onSubmit={submit} className="my-3"><fieldset disabled={busy || stale || !review.du_dieu_kien}>
        <label className="form-label d-block">Thời điểm nộp thực tế (múi giờ thiết bị)<input className="form-control" type="datetime-local" step="1" required value={date} onChange={(event) => setDate(event.target.value)} /></label>
        <AdmissionNotice schedule={review.lich_tuyen_sinh} outside={outside} confirmed={scheduleConfirmed} onConfirm={setScheduleConfirmed}/>
        <label className="form-label d-block">{outside ? 'Lý do ghi nhận nộp ngoài lịch * (nội bộ)' : 'Ghi chú nội bộ'}<textarea className="form-control" required={outside} rows={2} maxLength={4000} value={note} onChange={(event) => setNote(event.target.value)} /></label>
        <label className="d-block mb-2"><input type="checkbox" required checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} /> Tôi xác nhận đây là lần nộp thực tế cho trường.</label>
        <button className="btn btn-primary" disabled={!confirmed}>{busy ? 'Đang xác nhận…' : review.loai === 'LAN_DAU' ? 'Xác nhận đã nộp cho trường' : 'Xác nhận nộp bổ sung'}</button>
      </fieldset></form>}
      <h4>Lịch sử các lần nộp</h4>
      {!history.items.length && <p>Chưa có bằng chứng lần nộp được ghi nhận.</p>}
      {history.items.map((item) => <div key={item.id} className="dk-actions mb-2"><span>Lần {item.so_lan_nop} · {item.loai === 'LAN_DAU' ? 'Lần đầu' : 'Bổ sung'} · {thoiDiem(item.nop_luc)}</span><button className="btn btn-outline-primary btn-sm" disabled={busy} onClick={() => setSelected(item.id)}>Snapshot & phản hồi trường</button></div>)}
      <RegistrationPagination pagination={history.pagination} disabled={busy} onPage={reload} />
      {selected && <SubmissionDetail key={`${selected}-${query.revision}`} url={`${url}/${selected}`} review={review} editable={editable && selected === review.lan_nop_moi_nhat_id && ['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'].includes(review.trang_thai_dang_ky)} onSaved={onSaved} />}
    </>}
  </section>
}

function SubmissionDetail({ url, review, editable, onSaved }) {
  const { user } = useAuth()
  const [item, setItem] = useState(null)
  const [events, setEvents] = useState(null)
  const [page, setPage] = useState(1)
  const [error, setError] = useState('')
  const files = useGiayToFiles(url, setError)
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([api.get(url, { signal: controller.signal }), api.get(`${url}/phan-hoi`, { params: { page }, signal: controller.signal })])
      .then(([detail, feedback]) => { if (!controller.signal.aborted) { setItem(detail.data.data); setEvents(feedback.data.data) } })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [url, page])
  return <div className="dk-subpanel mt-3"><h4>Chi tiết bằng chứng lần nộp</h4>
    {error && <p className="alert alert-danger">{error}</p>}
    {item && <><p>Lần {item.so_lan_nop} · Nộp: {thoiDiem(item.nop_luc)} · Ghi nhận: {thoiDiem(item.created_at)}</p>
      {user.role !== 'STUDENT' && item.ghi_chu_noi_bo && <p className="dk-text">Ghi chú nội bộ: {item.ghi_chu_noi_bo}</p>}
      {item.chi_tiet.map(({ id, snapshot: snap }) => <div key={id} className="border rounded p-2 mb-2"><strong>{snap.ma_yeu_cau} · {snap.ten_yeu_cau}</strong><p className="dk-text">{snap.mo_ta}</p>
        <p>{snap.trang_thai === 'NOT_REQUIRED' ? `Miễn: ${snap.ly_do_khong_yeu_cau}` : 'Đã rà soát đạt khi nộp'} · {snap.yeu_cau_ban_giay ? `Bản giấy: ${snap.trang_thai_ban_giay} · ${thoiDiem(snap.ngay_nhan_ban_giay)}` : 'Không yêu cầu bản giấy'}</p>
        {snap.phien_ban && <ScanVersionFiles version={snap.phien_ban} getFile={files.getFile} />}
      </div>)}
      <GiayToPreview preview={files.preview} onClose={() => files.setPreview(null)} />
    </>}
    <h4>Phản hồi thực tế từ trường</h4><p className="text-muted">Phản hồi trường được ghi riêng, không tự đổi kết quả đậu/trượt hoặc duyệt giấy tờ nội bộ.</p>
    {events && <>{!events.items.length && <p>Chưa có phản hồi từ trường.</p>}<ol>{events.items.map((entry) => <li key={entry.id}><strong>{feedbackLabels[entry.phan_hoi]}</strong> · {thoiDiem(entry.phan_hoi_luc)}<p className="dk-text">{entry.noi_dung_phan_hoi}</p>{entry.yeu_cau_bo_sung_ids.length > 0 && <p>Yêu cầu cần bổ sung: {entry.yeu_cau_bo_sung_ids.map((id) => `#${id}`).join(', ')}</p>}{user.role !== 'STUDENT' && entry.ly_do && <p>Ghi chú nội bộ: {entry.ly_do}</p>}</li>)}</ol><RegistrationPagination pagination={events.pagination} onPage={setPage} /></>}
    {editable && item && <FeedbackForm url={url} review={review} onSaved={onSaved} />}
  </div>
}

function FeedbackForm({ url, review, onSaved }) {
  const [kind, setKind] = useState('CHAP_NHAN')
  const [date, setDate] = useState('')
  const [content, setContent] = useState('')
  const [note, setNote] = useState('')
  const [ids, setIds] = useState([])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [stale, setStale] = useState(false)
  const submitting = useRef(false)
  async function save(event) {
    event.preventDefault()
    if (submitting.current || stale) return
    if (!content.trim() || (kind !== 'CHAP_NHAN' && !ids.length)) { setError('Nhập phản hồi công khai và chọn yêu cầu cần bổ sung.'); return }
    submitting.current = true; setBusy(true); setError('')
    try {
      const { data } = await api.post(`${url}/phan-hoi`, { ma_ra_soat: review.ma_ra_soat, phan_hoi: kind, phan_hoi_luc: timestamp(date), noi_dung_phan_hoi: content.trim(), ghi_chu_noi_bo: note.trim() || null, yeu_cau_bo_sung_ids: kind === 'CHAP_NHAN' ? [] : ids })
      onSaved(data.message)
    } catch (failure) { setError(failure.response?.status === 409 ? '409 — Dữ liệu đã thay đổi. Tải lại trước khi ghi phản hồi.' : loiDangKy(failure)); setStale(failure.response?.status !== 422) }
    finally { submitting.current = false; setBusy(false) }
  }
  return <form onSubmit={save}><fieldset disabled={busy || stale}>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    <label className="form-label d-block">Loại phản hồi<select className="form-select" value={kind} onChange={(event) => setKind(event.target.value)}>{Object.entries(feedbackLabels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
    <label className="form-label d-block">Thời điểm trường phản hồi<input type="datetime-local" step="1" required className="form-control" value={date} onChange={(event) => setDate(event.target.value)} /></label>
    <label className="form-label d-block">Nội dung cho học sinh xem<textarea required maxLength={4000} className="form-control" value={content} onChange={(event) => setContent(event.target.value)} /></label>
    {kind !== 'CHAP_NHAN' && <div className="mb-2"><p>Yêu cầu cần bổ sung (không chọn mục đang được miễn):</p>{review.yeu_cau.map((doc) => <label key={doc.id} className="d-block"><input type="checkbox" disabled={doc.duoc_mien} checked={ids.includes(doc.id)} onChange={(event) => setIds((old) => event.target.checked ? [...old, doc.id] : old.filter((id) => id !== doc.id))} /> #{doc.id} · {doc.ten_yeu_cau}</label>)}</div>}
    <label className="form-label d-block">Ghi chú nội bộ<textarea maxLength={4000} className="form-control" value={note} onChange={(event) => setNote(event.target.value)} /></label>
    <button className="btn btn-primary">{busy ? 'Đang ghi nhận…' : 'Ghi nhận phản hồi trường'}</button>
  </fieldset></form>
}
