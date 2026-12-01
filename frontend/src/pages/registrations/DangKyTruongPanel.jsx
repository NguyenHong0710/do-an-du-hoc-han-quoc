import { Link } from 'react-router-dom'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { watchHoSoSources } from '../../api/hoSoEvents.js'
import { dangKyApi, loiDangKy, thoiDiem, trangThaiDangKy } from './dangKyTruong.js'
import './dang-ky-truong.css'
import SchoolSubmissionTable from './SchoolSubmissionTable.jsx'
import ProgramIdentity from './ProgramIdentity.jsx'
import KetQuaDangKyForm from './KetQuaDangKyForm.jsx'
import LuaChonTruong, { ChonTruongForm } from './LuaChonTruong.jsx'

export function RegistrationPagination({ pagination, onPage, disabled = false }) {
  if (!pagination || pagination.last_page <= 1) return null
  return <nav className="dk-actions mt-3" aria-label="Phân trang">
    <button type="button" className="btn btn-outline-primary btn-sm" disabled={disabled || pagination.current_page <= 1} onClick={() => onPage(pagination.current_page - 1)}>Trước</button>
    <span>Trang {pagination.current_page}/{pagination.last_page} · {pagination.total} mục</span>
    <button type="button" className="btn btn-outline-primary btn-sm" disabled={disabled || pagination.current_page >= pagination.last_page} onClick={() => onPage(pagination.current_page + 1)}>Sau</button>
  </nav>
}

export default function DangKyTruongPanel({ hoSoId, onOfficialChanged, embedded = false, workflow = false, legacyIds = null, readOnlyIds = [], onSaved: onExternalSaved }) {
  const { user } = useAuth()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  const [adding, setAdding] = useState(false)
  const [selected, setSelected] = useState(null)
  // Refresh approval changes from B02 without discarding an open form.
  useEffect(() => watchHoSoSources(hoSoId, () => {
    if (workflow && !selected) setQuery(current => ({ ...current, revision: current.revision + 1 }))
  }), [hoSoId, workflow, selected])
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      api.get(dangKyApi(hoSoId), { params: { page: query.page, ...(workflow ? { buoc_04: 1 } : {}) }, signal: controller.signal }),
      api.get(dangKyApi(hoSoId) + '/lua-chon-chinh-thuc', { params: { kem_lich_su: 0 }, signal: controller.signal }),
    ]).then(([list, choice]) => {
      if (!controller.signal.aborted) setResult({ ...list.data.data, selection: choice.data.data })
    }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [hoSoId, query, workflow])
  function refresh(page = query.page) {
    setResult(null); setError(''); setAdding(false); setSelected(null)
    setQuery((current) => ({ page, revision: current.revision + 1 }))
  }
  const editable = ['ADMIN', 'STAFF'].includes(user.role) && result?.ho_so.trang_thai === 'DANG_XU_LY'
  function open(item, mode) { setSelected({ id: item.id, mode }); setAdding(false) }
  function saved(message) { setNotice(message); refresh(); onExternalSaved?.() }
  function officialSaved(message) { saved(message); onOfficialChanged?.() }
  if (result?.quy_trinh_truong_san_sang && !legacyIds) return <section className="dk-panel"><p>Nộp hồ sơ, phỏng vấn, Invoice và xác nhận trường được xử lý tại các bước tương ứng trong Tiến độ hồ sơ.</p><Link className="btn btn-primary" to={user.role === 'ADMIN' ? `/admin/ho-so/${hoSoId}#buoc-04` : `/${user.role === 'STAFF'?'staff':'hoc-sinh'}/ho-so/${hoSoId}/tien-do#buoc-04`}>Mở Bước 04–13</Link></section>
  return <section className="dk-panel" id={workflow ? 'nop-ho-so-truong' : 'dang-ky-truong'} aria-labelledby="dk-title">
    <div className="dk-actions dk-heading"><div><h2 id="dk-title">{legacyIds ? 'Thông tin trường đã nộp trước đây' : workflow ? 'Bước 04 – Nộp hồ sơ cho trường' : embedded ? 'Đăng ký trường' : 'Danh sách đăng ký'}</h2>{result && !embedded && <p className="text-muted mb-0">{result.ho_so.ma_ho_so} · {result.ho_so.ho_ten}</p>}</div>
      <div className="dk-actions">{editable && !workflow && <button type="button" className="btn btn-primary" onClick={() => { setAdding(!adding); setSelected(null) }}>{adding ? 'Đóng form' : 'Thêm đăng ký'}</button>}{(!workflow || error) && <button type="button" className="btn btn-outline-primary" onClick={() => refresh()}>Tải lại</button>}</div>
    </div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error}</div> : !result ? <p role="status">Đang tải đăng ký…</p> : <>
      {!editable && user.role !== 'STUDENT' && <p className="alert alert-info">Chỉ hồ sơ đang xử lý mới được thay đổi đăng ký hoặc lựa chọn trường.</p>}
      {!workflow && <LuaChonTruong key={result.selection.phien_ban_lua_chon} hoSoId={hoSoId} selection={result.selection} canChoose={editable && user.role === 'ADMIN'} onSaved={officialSaved} />}
      {adding && editable && <AddRegistration hoSoId={hoSoId} onSaved={(message) => { setNotice(message); refresh(1) }} />}
      {workflow ? <SchoolSubmissionTable hoSoId={hoSoId} result={legacyIds ? {...result,items:result.items.filter(row=>legacyIds.includes(row.id))} : result} editable={editable} readOnlyIds={readOnlyIds} onSaved={saved} onReload={()=>refresh()}/> : !result.items.length ? <p className="text-muted">Chưa có đăng ký trường.</p> : <div className="dk-table-wrap"><table className="table dk-table"><thead><tr><th>Trường / Chương trình</th><th>Hệ / Kỳ</th><th>Tình trạng</th><th>Phỏng vấn / Kết quả</th><th>Thao tác</th></tr></thead><tbody>
        {result.items.map((item) => <tr key={item.id}>
          <td><strong>{item.chuong_trinh.truong.ten_truong}</strong><small className="d-block text-muted">{item.chuong_trinh.ten_chuong_trinh}</small>{result.selection.dang_ky_chinh_thuc_id === item.id && <small className="d-block text-success fw-bold">Trường chính thức</small>}</td>
          <td>{item.chuong_trinh.he_du_hoc.ma_he}<small className="d-block">Tháng {item.chuong_trinh.thang_nhap_hoc}/{item.chuong_trinh.nam_tuyen_sinh}</small></td>
          <td>{trangThaiDangKy[item.trang_thai]}{workflow && item.trang_thai === 'CHUAN_BI' && <small className="d-block">{item.trang_thai_phe_duyet === 'DA_DUYET' ? 'Đã duyệt lựa chọn' : 'Cần phê duyệt tại Bước 02'}</small>}{item.ket_thuc_theo_duoi_luc && <small className="d-block">Đã ngừng theo đuổi</small>}{item.ngay_nop && <small className="d-block text-muted">Nộp: {thoiDiem(item.ngay_nop)}</small>}</td>
          <td>{item.ngay_phong_van && <small className="d-block">Phỏng vấn: {thoiDiem(item.ngay_phong_van)}</small>}{item.ngay_ket_qua && <small className="d-block">Kết quả: {thoiDiem(item.ngay_ket_qua)}</small>}{item.noi_dung_ket_qua ? <p className="dk-result-summary mb-0">{item.noi_dung_ket_qua}</p> : !item.ngay_phong_van && <span className="text-muted">Chưa có</span>}</td>
          <td><div className="dk-actions">
            {editable && ['CHUAN_BI', 'DA_NOP', 'CHO_PHONG_VAN'].includes(item.trang_thai) && (!workflow || item.trang_thai !== 'CHUAN_BI' || item.trang_thai_phe_duyet === 'DA_DUYET') && <button type="button" className="btn btn-primary btn-sm" onClick={() => open(item, 'edit')}>Cập nhật thông tin</button>}
            {!result.selection.quy_trinh_truong && editable && user.role === 'ADMIN' && item.trang_thai === 'DAU' && result.selection.dang_ky_chinh_thuc_id !== item.id && <button type="button" className="btn btn-outline-primary btn-sm" onClick={() => open(item, 'choose')}>Chọn chính thức</button>}
            <button type="button" className="btn btn-outline-secondary btn-sm" aria-expanded={selected?.id === item.id && selected.mode === 'history'} onClick={() => selected?.id === item.id && selected.mode === 'history' ? setSelected(null) : open(item, 'history')}>{selected?.id === item.id && selected.mode === 'history' ? 'Ẩn lịch sử' : 'Chi tiết & lịch sử'}</button>
            {editable && !workflow && item.trang_thai === 'CHUAN_BI' && result.selection.chuong_trinh_hien_tai_id !== item.chuong_trinh_truong_id && <button type="button" className="btn btn-outline-danger btn-sm" onClick={() => open(item, 'withdraw')}>Rút đăng ký</button>}
          </div></td>
        </tr>)}
      </tbody></table></div>}
      <RegistrationPagination pagination={result.pagination} onPage={refresh} />
      {selected && !workflow && <RegistrationAction workflow={workflow} key={selected.id + '-' + selected.mode} hoSoId={hoSoId} selected={selected} editable={editable} selection={result.selection} onOfficialSaved={officialSaved} onClose={() => setSelected(null)} onSaved={saved} />}
    </>}
  </section>
}

function AddRegistration({ hoSoId, onSaved }) {
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState({ search: '', page: 1 })
  const [options, setOptions] = useState(null)
  const [selected, setSelected] = useState(null)
  const [note, setNote] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [uncertain, setUncertain] = useState(false)
  const submitting = useRef(false)
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${dangKyApi(hoSoId)}/chuong-trinh`, { params: query, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setOptions(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [hoSoId, query])
  function load(next) { setOptions(null); setError(''); setQuery(next) }
  async function save(event) {
    event.preventDefault()
    if (!selected || submitting.current || uncertain) return
    submitting.current = true; setBusy(true); setError('')
    try {
      const { data } = await api.post(dangKyApi(hoSoId), { chuong_trinh_truong_id: selected.id, ghi_chu: note.trim() || null })
      onSaved(data.message)
    } catch (failure) {
      setError(loiDangKy(failure))
      setUncertain(failure.response?.status !== 422)
    } finally { submitting.current = false; setBusy(false) }
  }
  return <div className="dk-subpanel">
    <h3>Thêm chương trình đăng ký</h3>
    <form className="dk-actions mb-3" onSubmit={(event) => { event.preventDefault(); load({ search: search.trim(), page: 1 }) }}>
      <label htmlFor="dk-search" className="visually-hidden">Tìm trường hoặc chương trình</label><input id="dk-search" className="form-control dk-search" placeholder="Tên trường, mã hoặc tên chương trình" maxLength={255} value={search} onChange={(event) => setSearch(event.target.value)} disabled={busy || uncertain} /><button className="btn btn-outline-primary" disabled={busy || uncertain}>Tìm kiếm</button>
    </form>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    {uncertain && <p className="alert alert-warning">Hãy bấm “Tải lại” danh sách để kiểm tra kết quả trước khi thao tác tiếp.</p>}
    {!options ? <p role="status">{error ? 'Chưa tải được lựa chọn. Hãy tìm kiếm lại hoặc tải lại danh sách.' : 'Đang tải chương trình…'}</p> : <>
      {!options.items.length && <p>Không còn chương trình phù hợp với tìm kiếm. Chương trình đã đăng ký, kể cả đã rút, không được chọn lại trong hồ sơ này.</p>}
      <div className="dk-options">{options.items.map((program) => <label key={program.id} className="dk-option"><input type="radio" name="dk-program" checked={selected?.id === program.id} onChange={() => setSelected(program)} disabled={busy || uncertain} /><span><strong>{program.truong}</strong> · {program.he_du_hoc} · Tháng {program.thang_nhap_hoc}/{program.nam_tuyen_sinh}<small className="d-block text-muted">{program.ten_chuong_trinh}</small><small className="d-block">{program.can_xac_minh_han_nop ? 'Chưa có hạn nộp — Cần xác minh' : `Hạn nộp: ${program.han_nop_ho_so.split('-').reverse().join('/')}`}</small></span></label>)}</div>
      <RegistrationPagination pagination={options.pagination} disabled={busy || uncertain} onPage={(page) => load({ ...query, page })} />
    </>}
    <form onSubmit={save} className="mt-3">
      {selected && <p className="alert alert-info">Đã chọn: {selected.ten_chuong_trinh}</p>}
      <label htmlFor="dk-note" className="form-label">Ghi chú nội bộ (không hiển thị cho học sinh)</label><textarea id="dk-note" className="form-control" rows={3} maxLength={4000} value={note} disabled={busy || uncertain} onChange={(event) => setNote(event.target.value)} />
      <button className="btn btn-primary mt-3" disabled={!selected || busy || uncertain}>{busy ? 'Đang lưu…' : 'Lưu đăng ký'}</button>
    </form>
  </div>
}

function RegistrationAction({ workflow, hoSoId, selected, editable, selection, onOfficialSaved, onClose, onSaved }) {
  const { user } = useAuth()
  const [item, setItem] = useState(null)
  const [error, setError] = useState('')
  const url = dangKyApi(hoSoId) + '/' + selected.id
  useEffect(() => {
    const controller = new AbortController()
    api.get(url, { signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setItem(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [url])
  return <section className="dk-subpanel mt-3" aria-label="Thông tin đăng ký">
    <div className="dk-actions dk-heading"><h3 className="h5">{item?.chuong_trinh.truong.ten_truong || 'Thông tin đăng ký'}</h3><button type="button" className="btn btn-outline-secondary btn-sm" onClick={onClose}>Đóng</button></div>
    {error ? <p className="alert alert-danger" role="alert">{error}</p> : !item ? <p role="status">Đang tải…</p> : <>
      <div><ProgramIdentity program={item.chuong_trinh}/><p>{trangThaiDangKy[item.trang_thai]}</p></div>
      {selected.mode === 'edit' && editable && (['CHUAN_BI', 'DA_NOP', 'CHO_PHONG_VAN'].includes(item.trang_thai) ? <KetQuaDangKyForm workflow={workflow} hoSoId={hoSoId} item={item} onSaved={onSaved} /> : <p>Trạng thái đã thay đổi. Hãy tải lại danh sách.</p>)}
      {selected.mode === 'choose' && editable && user.role === 'ADMIN' && item.trang_thai === 'DAU' && <ChonTruongForm hoSoId={hoSoId} registration={item} selection={selection} onSaved={onOfficialSaved} />}
      {selected.mode === 'withdraw' && editable && item.trang_thai === 'CHUAN_BI' && selection.chuong_trinh_hien_tai_id !== item.chuong_trinh_truong_id && <WithdrawForm url={url} onSaved={onSaved} />}
      {selected.mode === 'history' && <>
        {item.ngay_nop && <p>Ngày nộp: {thoiDiem(item.ngay_nop)}</p>}{item.ngay_phong_van && <p>Lịch phỏng vấn: {thoiDiem(item.ngay_phong_van)}</p>}
        {item.ngay_ket_qua && <p>Ngày kết quả: {thoiDiem(item.ngay_ket_qua)}</p>}{item.noi_dung_ket_qua && <p className="dk-text">{item.noi_dung_ket_qua}</p>}
        {item.ghi_chu && <p className="dk-text">Ghi chú nội bộ: {item.ghi_chu}</p>}{item.ly_do_rut && <p className="dk-text">Lý do rút (nội bộ): {item.ly_do_rut}</p>}
        <RegistrationHistory url={url} />
      </>}
    </>}
  </section>
}

function WithdrawForm({ url, onSaved }) {
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [blocked, setBlocked] = useState(false)
  const pending = useRef(false)
  async function save(event) {
    event.preventDefault()
    if (pending.current || blocked || !reason.trim()) return
    if (!window.confirm('Rút đăng ký này? Lịch sử được giữ; không thể tạo lại cùng chương trình trong hồ sơ.')) return
    pending.current = true; setBusy(true); setError('')
    try { const { data } = await api.patch(url + '/rut', { ly_do: reason.trim() }); onSaved(data.message) }
    catch (failure) { setError(loiDangKy(failure)); setBlocked(failure.response?.status !== 422) }
    finally { pending.current = false; setBusy(false) }
  }
  return <form onSubmit={save}>{error && <p className="alert alert-danger" role="alert">{error}</p>}{blocked && <p>Hãy tải lại danh sách trước khi thao tác tiếp.</p>}<fieldset disabled={busy || blocked}><label htmlFor="dk-reason" className="form-label">Lý do rút đăng ký * (nội bộ)</label><textarea id="dk-reason" required maxLength={4000} className="form-control" value={reason} onChange={(event) => setReason(event.target.value)} /><button className="btn btn-danger mt-3">{busy ? 'Đang lưu…' : 'Xác nhận rút'}</button></fieldset></form>
}

export function RegistrationHistory({ url }) {
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [history, setHistory] = useState(null)
  const [error, setError] = useState('')
  const hoSoId = url.match(/^\/ho-so-du-hoc\/(\d+)\//)?.[1]
  useEffect(() => hoSoId ? watchHoSoSources(hoSoId, () => setRevision(value => value + 1)) : undefined, [hoSoId])
  useEffect(() => {
    const controller = new AbortController()
    api.get(url + '/lich-su', { params: { page }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) { setHistory(data.data); setError('') } })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [url, page, revision])
  const labels = { GUI_BO_SUNG: 'Đã gửi bổ sung', TAO: 'Tạo đăng ký', RUT: 'Rút đăng ký', CAP_NHAT_KET_QUA: 'Cập nhật lịch / kết quả', GHI_NHAN_NOP_THU_CONG: 'Ghi nhận nộp thủ công', NOP_LAN_DAU: 'Xác nhận nộp lần đầu', NOP_BO_SUNG: 'Xác nhận nộp bổ sung', PHAN_HOI_TRUONG: 'Phản hồi từ trường' }
  return error ? <p role="alert">{error}</p> : !history ? <p role="status">Đang tải lịch sử…</p> : <>
    <ol className="dk-history">{history.items.map((event) => <li key={event.id}><strong>{labels[event.su_kien] || event.su_kien}</strong> · {event.trang_thai_truoc && event.trang_thai_truoc !== event.trang_thai_sau && trangThaiDangKy[event.trang_thai_truoc] + ' → '}{trangThaiDangKy[event.trang_thai_sau]}
      <small className="d-block text-muted">Ghi nhận: {thoiDiem(event.created_at)}{event.nguoi_thuc_hien ? ' · ' + event.nguoi_thuc_hien : event.nguoi_thuc_hien_id && ' · Tài khoản #' + event.nguoi_thuc_hien_id}</small>
      {event.ngay_nop_thuc_te && <small className="d-block">Nộp thực tế: {thoiDiem(event.ngay_nop_thuc_te)}</small>}{event.ngay_phong_van && <small className="d-block">Phỏng vấn: {thoiDiem(event.ngay_phong_van)}</small>}{event.ngay_ket_qua && <small className="d-block">Kết quả: {thoiDiem(event.ngay_ket_qua)}</small>}
      {event.gui_bo_sung_luc && <p>Đã gửi bổ sung: {thoiDiem(event.gui_bo_sung_luc)}</p>}{event.noi_dung && <p className="dk-text">{event.noi_dung}</p>}
      {event.noi_dung_ket_qua && <p className="dk-text">{event.noi_dung_ket_qua}</p>}{event.ly_do && <p className="dk-text">{event.ly_do}</p>}
    </li>)}</ol>
    <RegistrationPagination pagination={history.pagination} onPage={(next) => { setHistory(null); setError(''); setPage(next) }} />
  </>
}
