import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { dangKyApi, loiDangKy, thoiDiem } from './dangKyTruong.js'

export function ChonTruongForm({ hoSoId, selection, registration, onSaved }) {
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [stale, setStale] = useState(false)
  const submitting = useRef(false)
  const mustExplain = selection.chuong_trinh_hien_tai_id !== null
  async function save(event) {
    event.preventDefault()
    if (submitting.current || stale) return
    if (mustExplain && !reason.trim()) { setError('Vui lòng nhập lý do đổi, bỏ hoặc xác nhận lại liên kết cũ.'); return }
    const label = registration ? `Chọn ${registration.chuong_trinh.ten_chuong_trinh} làm trường chính thức?` : 'Bỏ lựa chọn trường hiện tại?'
    if (!window.confirm(label)) return
    submitting.current = true; setBusy(true); setError('')
    try {
      const { data } = await api.patch(`${dangKyApi(hoSoId)}/lua-chon-chinh-thuc`, {
        dang_ky_truong_id: registration?.id ?? null,
        phien_ban_lua_chon: selection.phien_ban_lua_chon,
        chuong_trinh_hien_tai_id: selection.chuong_trinh_hien_tai_id,
        ly_do: reason.trim() || null,
      })
      onSaved(data.message)
    } catch (failure) { setError(loiDangKy(failure)); setStale(failure.response?.status !== 422) }
    finally { submitting.current = false; setBusy(false) }
  }
  return <form className="dk-subpanel mt-3" onSubmit={save}>
    <h3>{registration ? 'Chọn trường chính thức' : 'Bỏ lựa chọn trường'}</h3>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    {stale && <p>Hãy tải lại danh sách để xem lựa chọn mới nhất trước khi thao tác tiếp.</p>}
    <fieldset disabled={busy || stale}><label htmlFor={`dk-choice-reason-${registration?.id ?? 'clear'}`} className="form-label">Lý do (nội bộ){mustExplain ? ' *' : ''}</label><textarea id={`dk-choice-reason-${registration?.id ?? 'clear'}`} className="form-control" rows={2} required={mustExplain} maxLength={4000} value={reason} onChange={(event) => setReason(event.target.value)} /><button className={`btn mt-3 ${registration ? 'btn-primary' : 'btn-outline-danger'}`}>{busy ? 'Đang lưu…' : registration ? 'Xác nhận chọn trường chính thức' : 'Xác nhận bỏ lựa chọn'}</button></fieldset>
  </form>
}

export default function LuaChonTruong({ hoSoId, selection, canChoose, onSaved }) {
  const [clearing, setClearing] = useState(false)
  const [showHistory, setShowHistory] = useState(false)
  return <section className="dk-subpanel" aria-label="Trường chính thức">
    <h3>Trường chính thức</h3>
    {selection.can_ra_soat_lien_ket_cu ? <p className="alert alert-warning">Liên kết cũ cần rà soát: {selection.chuong_trinh_hien_tai?.ten_chuong_trinh}. Chưa xác nhận đây là trường đã đậu hoặc trường chính thức.</p>
      : selection.dang_ky_chinh_thuc_id ? <p className="alert alert-success">{selection.chuong_trinh_hien_tai?.ten_chuong_trinh}</p> : <p>Chưa chọn trường chính thức. Kết quả đậu không tự tạo lựa chọn.</p>}
    <div className="dk-actions"><button type="button" className="btn btn-outline-primary btn-sm" onClick={() => setShowHistory(!showHistory)}>{showHistory ? 'Ẩn lịch sử lựa chọn' : 'Lịch sử lựa chọn'}</button>{canChoose && selection.chuong_trinh_hien_tai_id !== null && <button type="button" className="btn btn-outline-danger btn-sm" onClick={() => setClearing(!clearing)}>{clearing ? 'Đóng form' : 'Bỏ lựa chọn hiện tại'}</button>}</div>
    {clearing && canChoose && <ChonTruongForm hoSoId={hoSoId} selection={selection} registration={null} onSaved={onSaved} />}
    {showHistory && <ChoiceHistory hoSoId={hoSoId} />}
  </section>
}

function ChoiceHistory({ hoSoId }) {
  const [page, setPage] = useState(1)
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${dangKyApi(hoSoId)}/lua-chon-chinh-thuc`, { params: { page }, signal: controller.signal }).then((response) => {
      if (!controller.signal.aborted) setData(response.data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [hoSoId, page])
  function load(next) { setData(null); setError(''); setPage(next) }
  return <div className="mt-3">{error ? <p className="alert alert-danger" role="alert">{error} Đóng và mở lại lịch sử để thử lại.</p> : !data ? <p role="status">Đang tải lịch sử…</p> : <>
    {!data.items.length ? <p>Chưa có lịch sử lựa chọn.</p> : <ol className="dk-history">{data.items.map((event) => <li key={event.id}><strong>{{ CHON: 'Chọn trường', DOI: 'Đổi trường', BO: 'Bỏ lựa chọn' }[event.su_kien]}</strong><p>{event.chuong_trinh_truoc || 'Chưa có'} → {event.chuong_trinh_sau || 'Chưa chọn trường'}</p><small className="d-block text-muted">{thoiDiem(event.created_at)}{event.nguoi_thuc_hien_id ? ` · Tài khoản #${event.nguoi_thuc_hien_id}` : ''}</small>{event.ly_do && <p className="dk-text">Lý do nội bộ: {event.ly_do}</p>}</li>)}</ol>}
    {data.pagination.last_page > 1 && <nav className="dk-actions" aria-label="Phân trang lịch sử lựa chọn"><button type="button" className="btn btn-outline-primary btn-sm" disabled={page <= 1} onClick={() => load(page - 1)}>Trước</button><span>Trang {page}/{data.pagination.last_page}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={page >= data.pagination.last_page} onClick={() => load(page + 1)}>Sau</button></nav>}
  </>}</div>
}
