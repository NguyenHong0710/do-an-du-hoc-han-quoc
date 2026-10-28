import ScanVersionFiles from './ScanVersionFiles.jsx'
import ScanFilesInput from './ScanFilesInput.jsx'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import { dangKyApi, loiDangKy, thoiDiem } from '../registrations/dangKyTruong.js'
import { canChiRoPhienBan, canLyDo, thaoTacGiayTo, trangThaiBanGiay, trangThaiGiayTo as trangThaiChung, trangThaiPhienBan } from './giayTo.js'
import { GiayToPreview } from './fileGiayTo.jsx'
import { useGiayToFiles } from './useGiayToFiles.js'
import './giay-to.css'

const events = { ...thaoTacGiayTo, TAO: 'Tạo yêu cầu', SUA: 'Sửa yêu cầu', CHON_PHIEN_BAN: 'Chọn / đổi phiên bản chung' }
const sourceLabel = { CHUNG: 'Giấy tờ chung', RIENG: 'Tài liệu riêng của trường' }
const trangThaiGiayTo = { ...trangThaiChung, SUBMITTED: 'Có file – chờ kiểm tra' }

function useMutation(onSaved) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [blocked, setBlocked] = useState(false)
  const pending = useRef(false)
  const alive = useRef(false)
  useEffect(() => { alive.current = true; return () => { alive.current = false } }, [])
  async function run(method, url, data) {
    if (pending.current || blocked) return
    pending.current = true; setBusy(true); setError('')
    try {
      await api.request({ method, url, data, timeout: 120000 })
      if (alive.current) onSaved('Đã lưu yêu cầu và lịch sử xử lý.')
    } catch (failure) {
      if (alive.current) { setError(loiDangKy(failure)); setBlocked(failure.response?.status !== 422) }
    } finally { pending.current = false; if (alive.current) setBusy(false) }
  }
  return { run, busy, error, setError, disabled: busy || blocked, blocked }
}

function MutationError({ state }) {
  return <>{state.error && <div className="alert alert-danger" role="alert">{state.error}</div>}{state.blocked && <p className="alert alert-warning">Hãy bấm “Tải lại checklist” trước khi thao tác tiếp.</p>}</>
}

export default function GiayToTruongPanel({ hoSoId, dangKyId }) {
  const { user } = useAuth()
  const base = `${dangKyApi(hoSoId)}/${dangKyId}/giay-to`
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [selected, setSelected] = useState(null)
  const [adding, setAdding] = useState(false)
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  useEffect(() => {
    const controller = new AbortController()
    api.get(base, { params: { page: query.page }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setResult(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, query])
  function reload(message = '') {
    setResult(null); setError(''); setNotice(message); setAdding(false)
    setQuery((current) => ({ ...current, revision: current.revision + 1 }))
  }
  const editable = result?.ho_so.trang_thai === 'DANG_XU_LY'
  const manager = ['ADMIN', 'STAFF'].includes(user.role)
  return <section className="dk-subpanel mt-4" aria-label="Giấy tờ yêu cầu của trường">
    <div className="dk-actions dk-heading"><h3>Giấy tờ yêu cầu của trường</h3><div className="dk-actions">{editable && manager && <button className="btn btn-primary" onClick={() => setAdding(!adding)}>{adding ? 'Đóng form' : 'Thêm yêu cầu'}</button>}<button className="btn btn-outline-primary" onClick={() => reload()}>Tải lại checklist</button></div></div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error}</div> : !result ? <p role="status">Đang tải checklist…</p> : <>
      {!editable && <p className="alert alert-info">Hồ sơ hiện chỉ được xem và tải file theo quyền.</p>}
      {adding && editable && manager && <RequirementForm base={base} onSaved={reload} />}
      {!result.co_yeu_cau ? <p>Checklist chưa có yêu cầu. Cần người phụ trách rà soát; danh sách rỗng không có nghĩa đã đủ giấy tờ.</p> : <div className="gt-grid">{result.items.map((doc) => <article className="dk-subpanel" key={doc.id}>
        <h4 className="h6">{doc.ma_yeu_cau} · {doc.ten_yeu_cau}</h4><p>{sourceLabel[doc.nguon_tai_lieu]}<br /><strong>{trangThaiGiayTo[doc.trang_thai]}</strong><br />Bản giấy: {doc.yeu_cau_ban_giay ? trangThaiBanGiay[doc.trang_thai_ban_giay] : 'Không yêu cầu'}</p>
        {doc.phien_ban_duoc_chon && <p className="small">Đang dùng phiên bản {doc.phien_ban_duoc_chon.so_phien_ban}: {doc.phien_ban_duoc_chon.ten_file_goc}</p>}
        <button className="btn btn-outline-primary btn-sm" onClick={() => setSelected(doc.id)}>Chi tiết yêu cầu</button>
      </article>)}</div>}
      <RegistrationPagination pagination={result.pagination} onPage={(page) => { setResult(null); setSelected(null); setQuery({ ...query, page }) }} />
      {selected && <RequirementDetail key={`${selected}-${query.revision}`} base={`${base}/${selected}`} listBase={base} editable={editable} manager={manager} onSaved={reload} onClose={() => setSelected(null)} />}
    </>}
  </section>
}

function RequirementForm({ base, doc, onSaved }) {
  const [code, setCode] = useState(doc?.ma_yeu_cau || '')
  const [name, setName] = useState(doc?.ten_yeu_cau || '')
  const [description, setDescription] = useState(doc?.mo_ta || '')
  const [source, setSource] = useState(doc?.nguon_tai_lieu || 'CHUNG')
  const [type, setType] = useState(doc?.loai_giay_to_id || '')
  const [paper, setPaper] = useState(doc?.yeu_cau_ban_giay || false)
  const [note, setNote] = useState(doc?.ghi_chu_noi_bo || '')
  const [reason, setReason] = useState('')
  const [types, setTypes] = useState([])
  const state = useMutation(onSaved)
  const { setError: setLoadError } = state
  useEffect(() => {
    if (doc) return
    const controller = new AbortController()
    api.get(`${base}/loai-giay-to`, { signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setTypes(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setLoadError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, doc, setLoadError])
  function save(event) {
    event.preventDefault()
    if (!name.trim()) { state.setError('Vui lòng nhập tên yêu cầu.'); return }
    state.run(doc ? 'PUT' : 'POST', doc ? `${base}/${doc.id}` : base, { ma_yeu_cau: code.trim(), ten_yeu_cau: name.trim(), mo_ta: description.trim() || null,
      yeu_cau_ban_giay: paper, ghi_chu_noi_bo: note.trim() || null, noi_dung: reason.trim() || null,
      ...(doc ? { phien_ban_cap_nhat: doc.phien_ban_cap_nhat } : { nguon_tai_lieu: source, ...(source === 'CHUNG' ? { loai_giay_to_id: Number(type) } : {}) }) })
  }
  return <form className="gt-form dk-subpanel mt-3" onSubmit={save}><h4 className="h5">{doc ? 'Sửa yêu cầu' : 'Thêm yêu cầu giấy tờ'}</h4><MutationError state={state} /><fieldset disabled={state.disabled}>
    <label className="form-label d-block">Mã yêu cầu *<input className="form-control" value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} required maxLength={50} pattern="[A-Z0-9][A-Z0-9_-]*" /></label>
    <label className="form-label d-block">Tên yêu cầu *<input className="form-control" value={name} onChange={(e) => setName(e.target.value)} required maxLength={255} /></label>
    <label className="form-label d-block">Mô tả cho học sinh<textarea className="form-control" value={description} onChange={(e) => setDescription(e.target.value)} rows={3} maxLength={4000} /></label>
    {!doc && <><label className="form-label d-block">Nguồn tài liệu<select className="form-select" value={source} onChange={(e) => setSource(e.target.value)}>{Object.entries(sourceLabel).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
      {source === 'CHUNG' && <label className="form-label d-block">Loại giấy tờ trong hồ sơ *<select className="form-select" required value={type} onChange={(e) => setType(e.target.value)}><option value="">Chọn loại giấy tờ</option>{types.map((item) => <option value={item.id} key={item.id}>{item.ten_loai}</option>)}</select></label>}</>}
    <label className="form-check mb-3"><input className="form-check-input" type="checkbox" checked={paper} onChange={(e) => setPaper(e.target.checked)} /><span className="form-check-label">Yêu cầu bản giấy riêng cho đăng ký này</span></label>
    {doc && <p className="small text-muted">Nguồn và loại giấy tờ được giữ để bảo toàn lịch sử. Đổi tên, mô tả hoặc yêu cầu bản giấy sẽ bỏ lựa chọn file và kết quả hiện tại để kiểm tra lại; các phiên bản cũ vẫn được giữ.</p>}
    <label className="form-label d-block">Nội dung / lý do cho học sinh<textarea className="form-control" value={reason} onChange={(e) => setReason(e.target.value)} rows={2} maxLength={4000} required={doc?.trang_thai_ban_giay === 'DA_NHAN' && paper !== doc.yeu_cau_ban_giay} /></label>
    <label className="form-label d-block">Ghi chú nội bộ<textarea className="form-control" value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={4000} /></label>
    <button className="btn btn-primary">{state.busy ? 'Đang lưu…' : 'Lưu yêu cầu'}</button>
  </fieldset></form>
}

export function RequirementDetail({ base, listBase, editable: mayEdit, manager, onSaved, onClose, supplement = false, expectedRevision, onBusyChange }) {
  const [doc, setDoc] = useState(null)
  const stale=doc && expectedRevision!=null && doc.phien_ban_cap_nhat!==expectedRevision
  const editable = mayEdit && !doc?.gui_bo_sung_luc && !stale
  const [versions, setVersions] = useState(null)
  const [history, setHistory] = useState(null)
  const [pages, setPages] = useState({ versions: 1, history: 1 })
  const [error, setError] = useState('')
  const [editing, setEditing] = useState(false)
  const [files, setFiles] = useState([])
  const [action, setAction] = useState('')
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const [paper, setPaper] = useState('')
  const state = useMutation(onSaved)
  useEffect(()=>{onBusyChange?.(state.busy)},[state.busy,onBusyChange])
  const { preview, setPreview, getFile } = useGiayToFiles(base, setError)
  useEffect(() => {
    const controller = new AbortController()
    api.get(base, { signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setDoc(data.data) }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base])
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${base}/phien-ban`, { params: { page: pages.versions }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setVersions(data.data) }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, pages.versions])
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${base}/lich-su`, { params: { page: pages.history }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setHistory(data.data) }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, pages.history])
  function upload(event) {
    event.preventDefault()
    if (!files.length || files.length>20 || files.some(file=>file.size<1 || !/\.(jpe?g|png|pdf)$/i.test(file.name)) || files.reduce((total,file)=>total+file.size,0)>10485760) { state.setError('Chọn tối đa 20 ảnh/PDF, tổng dung lượng không quá 10 MB.'); return }
    const payload = new FormData()
    files.forEach(file=>payload.append(files.length===1?'file':'files[]',file)); payload.append('phien_ban_cap_nhat', String(doc.phien_ban_cap_nhat))
    state.run('POST', `${base}/phien-ban`, payload)
  }
  function process(event) {
    event.preventDefault()
    if (canLyDo(action, doc) && !reason.trim()) { state.setError('Vui lòng nhập lý do cho học sinh xem.'); return }
    state.run('PATCH', `${base}/thao-tac`, { thao_tac: action, phien_ban_cap_nhat: doc.phien_ban_cap_nhat,
      ...(canChiRoPhienBan(action) ? { phien_ban_giay_to_id: doc.phien_ban_duoc_chon.id } : {}),
      ...(action === 'BAN_GIAY' ? { trang_thai_ban_giay: paper } : {}), noi_dung: reason.trim() || null, ghi_chu_noi_bo: note.trim() || null })
  }
  const fileButtons = version => <ScanVersionFiles version={version} getFile={getFile} />
  const actions = []
  if (doc) {
    if (doc.phien_ban_duoc_chon && ['SUBMITTED', 'PROCESSING'].includes(doc.trang_thai) && (doc.nguon_tai_lieu === 'CHUNG' || doc.phien_ban_duoc_chon.trang_thai_duyet === 'CHO_DUYET')) {
      if (doc.trang_thai === 'SUBMITTED') actions.push('XU_LY')
      if (doc.nguon_tai_lieu === 'RIENG' || doc.phien_ban_duoc_chon.trang_thai_duyet === 'CHAP_NHAN') actions.push('DUYET')
      actions.push('TU_CHOI')
    }
    actions.push(...(doc.trang_thai === 'NOT_REQUIRED' ? ['BO_MIEN'] : ['YEU_CAU_BO_SUNG', 'MIEN']))
    if (doc.yeu_cau_ban_giay) actions.push('BAN_GIAY')
  }
  return <section className="dk-subpanel mt-4"><div className="dk-actions dk-heading"><h4 className="h5">{doc?.ten_yeu_cau || 'Chi tiết yêu cầu'}</h4>{!supplement && <button className="btn btn-outline-secondary" onClick={onClose} disabled={state.busy}>Đóng chi tiết</button>}</div>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}<MutationError state={state} />
    {stale && <p role="alert" className="alert alert-warning">Yêu cầu đã thay đổi. Đóng và mở lại chi tiết để xem phiên bản mới trước khi thao tác.</p>}
    {!doc ? <p role="status">{error ? 'Chưa tải được yêu cầu.' : 'Đang tải…'}</p> : <>
      <p>{sourceLabel[doc.nguon_tai_lieu]} · <strong>{doc.tinh_trang_bo_sung || trangThaiGiayTo[doc.trang_thai]}</strong></p><p className="dk-text">{doc.mo_ta}</p>
      {doc.gui_bo_sung_luc && <p>Ngày gửi: {thoiDiem(doc.gui_bo_sung_luc)} · {doc.nguoi_xac_nhan_gui}</p>}
      <p>Bản giấy: {doc.yeu_cau_ban_giay ? trangThaiBanGiay[doc.trang_thai_ban_giay] : 'Không yêu cầu'}{doc.ngay_nhan_ban_giay && ` · Nhận ${thoiDiem(doc.ngay_nhan_ban_giay)}`}</p>
      {doc.noi_dung_yeu_cau_bo_sung && <p className="dk-text"><strong>Yêu cầu bổ sung: </strong>{doc.noi_dung_yeu_cau_bo_sung}</p>}{doc.ly_do_khong_yeu_cau && <p className="dk-text">Lý do miễn: {doc.ly_do_khong_yeu_cau}</p>}
      {manager && doc.ghi_chu_noi_bo && <p className="dk-text">Nội bộ: {doc.ghi_chu_noi_bo}</p>}
      {doc.phien_ban_duoc_chon ? <div className="mb-3"><p><strong>Đang sử dụng:</strong> phiên bản {doc.phien_ban_duoc_chon.so_phien_ban} · {doc.phien_ban_duoc_chon.ten_file_goc}</p>{fileButtons(doc.phien_ban_duoc_chon)}
        {doc.nguon_tai_lieu === 'CHUNG' && <p className="small mt-2">Đánh giá cấp hồ sơ: {trangThaiPhienBan[doc.phien_ban_duoc_chon.trang_thai_duyet]}. Trường vẫn cần đánh giá riêng.</p>}
      </div> : <p>Chưa có phiên bản được chọn.</p>}
      <GiayToPreview preview={preview} onClose={() => setPreview(null)} />
      {editable && manager && <><button className="btn btn-outline-primary mb-3" onClick={() => setEditing(!editing)}>{editing ? 'Đóng sửa yêu cầu' : 'Sửa yêu cầu'}</button>{editing && <RequirementForm base={listBase} doc={doc} onSaved={onSaved} />}</>}
      {editable && doc.trang_thai !== 'NOT_REQUIRED' && (doc.nguon_tai_lieu === 'RIENG' ? <form className="gt-form dk-subpanel" onSubmit={upload}><fieldset disabled={state.disabled}><legend className="h5">Tải tài liệu riêng</legend><ScanFilesInput id={`supplement-files-${doc.id}`} files={files} onChange={setFiles} disabled={state.disabled}/><p className="small text-muted">Ảnh tối đa 6000 px mỗi chiều và 24 triệu điểm ảnh. Mỗi lần tải tạo phiên bản mới, giữ file cũ.</p><button className="btn btn-primary" disabled={!files.length}>{state.busy ? 'Đang tải…' : 'Tải lên'}</button></fieldset></form> : manager && <CommonPicker base={base} doc={doc} onSaved={onSaved} />)}
      {editable && manager && <form className="gt-form dk-subpanel" onSubmit={process}><fieldset disabled={state.disabled}><legend className="h5">Đánh giá yêu cầu của trường</legend>
        <label className="form-label d-block">Thao tác<select className="form-select" required value={action} onChange={(e) => { setAction(e.target.value); setReason(''); setNote(''); setPaper('') }}><option value="">Chọn thao tác</option>{actions.map((value) => <option key={value} value={value}>{events[value]}</option>)}</select></label>
        {canChiRoPhienBan(action) && <p>Áp dụng cho phiên bản {doc.phien_ban_duoc_chon.so_phien_ban}: {doc.phien_ban_duoc_chon.ten_file_goc}.</p>}
        {action === 'BAN_GIAY' && <label className="form-label d-block">Bản giấy<select className="form-select" value={paper} required onChange={(e) => setPaper(e.target.value)}><option value="">Chọn trạng thái</option>{['CHUA_NHAN', 'DA_NHAN'].filter((v) => v !== doc.trang_thai_ban_giay).map((v) => <option value={v} key={v}>{trangThaiBanGiay[v]}</option>)}</select></label>}
        {action && <><label className="form-label d-block">Nội dung / lý do cho học sinh{canLyDo(action, doc) ? ' *' : ''}<textarea className="form-control" value={reason} onChange={(e) => setReason(e.target.value)} required={canLyDo(action, doc)} rows={3} maxLength={4000} /></label><label className="form-label d-block">Ghi chú nội bộ<textarea className="form-control" value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={4000} /></label><button className="btn btn-primary">{state.busy ? 'Đang lưu…' : 'Lưu đánh giá'}</button></>}
      </fieldset></form>}
      <details open={supplement ? undefined : true}><summary>Lịch sử phiên bản và xử lý giấy tờ</summary>
      <h4 className="h5 mt-4">Lịch sử phiên bản{doc.nguon_tai_lieu === 'CHUNG' ? ' đã sử dụng' : ' riêng'}</h4>
      {!versions ? <p>Đang tải phiên bản…</p> : <>{!versions.items.length ? <p>Chưa có phiên bản.</p> : <ol className="dk-history">{versions.items.map((v) => <li key={v.id}><strong>Phiên bản {v.so_phien_ban}</strong> · {v.ten_file_goc}<p>{thoiDiem(v.created_at)} · {trangThaiPhienBan[v.trang_thai_duyet]}</p>{v.ly_do_tu_choi && <p className="dk-text">{v.ly_do_tu_choi}</p>}{fileButtons(v)}</li>)}</ol>}<RegistrationPagination pagination={versions.pagination} onPage={(page) => { setVersions(null); setPages({ ...pages, versions: page }) }} /></>}
      <h4 className="h5 mt-4">Lịch sử yêu cầu</h4>
      {!history ? <p>Đang tải lịch sử…</p> : <>{!history.items.length ? <p>Chưa có lịch sử.</p> : <ol className="dk-history">{history.items.map((event) => <li key={event.id}><strong>{event.sau?.gui_bo_sung_luc && !event.truoc?.gui_bo_sung_luc ? 'Đã gửi bổ sung' : events[event.su_kien]}</strong> · {thoiDiem(event.created_at)}{manager && ` · Tài khoản #${event.nguoi_thuc_hien_id}`}<p>{event.truoc ? `${trangThaiGiayTo[event.truoc.trang_thai]} → ` : ''}{trangThaiGiayTo[event.sau.trang_thai]}</p>
        {event.noi_dung_cong_khai && <p className="dk-text">{event.noi_dung_cong_khai}</p>}
        {manager && event.ghi_chu_noi_bo && <p className="dk-text text-muted">Nội bộ: {event.ghi_chu_noi_bo}</p>}
        <details><summary>Thông tin thay đổi</summary><div className="gt-grid">{[['Trước', event.truoc], ['Sau', event.sau]].map(([label, snapshot]) => <div key={label}><strong>{label}</strong>{snapshot ? <><p>{snapshot.ma_yeu_cau} · {snapshot.ten_yeu_cau}</p><p className="dk-text">{snapshot.mo_ta}</p><p>File #{snapshot.phien_ban_duoc_chon_id || '—'} · Bản giấy: {snapshot.yeu_cau_ban_giay ? trangThaiBanGiay[snapshot.trang_thai_ban_giay] : 'Không yêu cầu'}{snapshot.ngay_nhan_ban_giay && ` · ${thoiDiem(snapshot.ngay_nhan_ban_giay)}`}</p><p className="dk-text">{snapshot.noi_dung_yeu_cau_bo_sung || snapshot.ly_do_khong_yeu_cau}</p></> : <p>Chưa có yêu cầu.</p>}</div>)}</div></details>
      </li>)}</ol>}<RegistrationPagination pagination={history.pagination} onPage={(page) => { setHistory(null); setPages({ ...pages, history: page }) }} /></>}
      </details>
    </>}
  </section>
}

function CommonPicker({ base, doc, onSaved }) {
  const [result, setResult] = useState(null)
  const [page, setPage] = useState(1)
  const [chosen, setChosen] = useState('')
  const [reason, setReason] = useState('')
  const state = useMutation(onSaved)
  const { setError: setLoadError } = state
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${base}/phien-ban-chung`, { params: { page }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setResult(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setLoadError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, page, setLoadError])
  function save(event) {
    event.preventDefault()
    const same = Number(chosen) === doc.phien_ban_duoc_chon_id
    if (same && !reason.trim()) { state.setError('Gửi lại cùng phiên bản cần lý do.'); return }
    state.run('PATCH', `${base}/thao-tac`, { thao_tac: 'CHON_PHIEN_BAN', phien_ban_cap_nhat: doc.phien_ban_cap_nhat, phien_ban_giay_to_id: Number(chosen), noi_dung: reason.trim() || null })
  }
  return <form className="gt-form dk-subpanel" onSubmit={save}><h4 className="h5">Chọn phiên bản giấy tờ chung</h4><MutationError state={state} /><fieldset disabled={state.disabled}>
    <p className="small text-muted">Có thể chọn phiên bản cũ. Kết quả của trường này cần được kiểm tra riêng; không tự dùng kết quả của hồ sơ hoặc trường khác.</p>
    {!result ? <p>Đang tải các phiên bản…</p> : <>{!result.items.length ? <p>Chưa có file chung thuộc loại giấy tờ này. Hãy tải lên tại mục Giấy tờ hồ sơ.</p> : <label className="form-label d-block">Phiên bản *<select className="form-select" required value={chosen} onChange={(e) => setChosen(e.target.value)}><option value="">Chọn file</option>{result.items.map((v) => <option key={v.id} value={v.id} disabled={v.id === doc.phien_ban_duoc_chon_id && doc.trang_thai !== 'NEEDS_SUPPLEMENT'}>v{v.so_phien_ban} · {v.ten_file_goc} · {trangThaiPhienBan[v.trang_thai_duyet]}</option>)}</select></label>}<RegistrationPagination pagination={result.pagination} disabled={state.disabled} onPage={(next) => { setResult(null); setChosen(''); setPage(next) }} /></>}
    <label className="form-label d-block mt-2">Nội dung / lý do cho học sinh<textarea className="form-control" value={reason} onChange={(e) => setReason(e.target.value)} rows={2} maxLength={4000} required={Number(chosen) === doc.phien_ban_duoc_chon_id} /></label><button className="btn btn-primary" disabled={!chosen}>{state.busy ? 'Đang lưu…' : 'Chọn phiên bản và chờ kiểm tra'}</button>
  </fieldset></form>
}
