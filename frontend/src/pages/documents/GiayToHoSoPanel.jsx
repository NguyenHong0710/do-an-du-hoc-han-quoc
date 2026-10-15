import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import { trangThaiHoSo } from '../admin/hoSo.js'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import { loiDangKy, thoiDiem } from '../registrations/dangKyTruong.js'
import { canChiRoPhienBan, canLyDo, giayToApi, thaoTacChoPhep, thaoTacGiayTo, trangThaiBanGiay, trangThaiGiayTo, trangThaiPhienBan } from './giayTo.js'
import '../registrations/dang-ky-truong.css'
import './giay-to.css'
import { GiayToPreview } from './fileGiayTo.jsx'
import { useGiayToFiles } from './useGiayToFiles.js'
import XacNhanDanhSach from './XacNhanDanhSach.jsx'

export default function GiayToHoSoPanel({ hoSoId, onReviewConfirmed }) {
  const { user } = useAuth()
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [selected, setSelected] = useState(null)
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  useEffect(() => {
    const controller = new AbortController()
    api.get(giayToApi(hoSoId), { params: { page: query.page }, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [hoSoId, query])
  function reload(message = '') {
    setResult(null); setError(''); setNotice(message)
    setQuery((current) => ({ ...current, revision: current.revision + 1 }))
  }
  return <section className="dk-panel" id="giay-to-ho-so">
    <div className="dk-actions dk-heading"><h2 className="mb-0">Giấy tờ hồ sơ</h2><button className="btn btn-outline-primary" onClick={() => reload()}>Tải lại giấy tờ</button></div>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error}</div> : !result ? <p role="status">Đang tải giấy tờ…</p> : <>
      <p>{result.ho_so.ma_ho_so} · {result.ho_so.ho_ten} · {trangThaiHoSo[result.ho_so.trang_thai]}</p>
      {result.ho_so.trang_thai !== 'DANG_XU_LY' && <div className="alert alert-info">Hồ sơ hiện chỉ được xem và tải file đã có.</div>}
      <p className="small text-muted">Bộ giấy tờ dùng chung của hồ sơ. Việc duyệt file và nhận bản giấy được theo dõi riêng.</p>
      {result.xac_nhan_danh_sach && <XacNhanDanhSach key={`${query.page}-${query.revision}`} hoSoId={hoSoId} review={result.xac_nhan_danh_sach} onSaved={(message) => { reload(message); onReviewConfirmed?.() }} onReload={() => reload()} onSelect={setSelected} />}
      {!result.items.length ? <p>Hồ sơ chưa có đầu mục giấy tờ. Vui lòng liên hệ người phụ trách.</p> : <div className="gt-grid">{result.items.map((doc) => <article className={`dk-subpanel ${selected === doc.id ? 'gt-selected' : ''}`} key={doc.id}>
        <h3>{doc.loai_giay_to.ten_loai}</h3><p><strong>{trangThaiGiayTo[doc.trang_thai]}</strong><br />Bản giấy: {trangThaiBanGiay[doc.trang_thai_ban_giay]}</p>
        {doc.phien_ban_hien_tai && <p className="small">Phiên bản {doc.phien_ban_hien_tai.so_phien_ban} · {doc.phien_ban_hien_tai.ten_file_goc}</p>}
        {doc.trang_thai === 'NEEDS_SUPPLEMENT' && <p className="dk-text">{doc.noi_dung_yeu_cau_bo_sung}</p>}
        <button className="btn btn-outline-primary" aria-pressed={selected === doc.id} onClick={() => setSelected(doc.id)}>Xem giấy tờ</button>
      </article>)}</div>}
      <RegistrationPagination pagination={result.pagination} onPage={(page) => { setResult(null); setSelected(null); setError(''); setQuery({ ...query, page }) }} />
      {selected && <DocumentDetail key={`${selected}-${query.revision}`} base={`${giayToApi(hoSoId)}/${selected}`} role={user.role} editable={result.ho_so.trang_thai === 'DANG_XU_LY'} onSaved={reload} onClose={() => setSelected(null)} />}
    </>}
  </section>
}

function DocumentDetail({ base, role, editable, onSaved, onClose }) {
  const [doc, setDoc] = useState(null)
  const [versions, setVersions] = useState(null)
  const [history, setHistory] = useState(null)
  const [pages, setPages] = useState({ versions: 1, history: 1 })
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [blocked, setBlocked] = useState(false)
  const [file, setFile] = useState(null)
  const [action, setAction] = useState('')
  const [paper, setPaper] = useState('')
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const { preview, setPreview, getFile } = useGiayToFiles(base, setError)
  const submitting = useRef(false)
  const alive = useRef(false)
  useEffect(() => {
    alive.current = true
    return () => { alive.current = false }
  }, [])
  useEffect(() => {
    const controller = new AbortController()
    api.get(base, { signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setDoc(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base])
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${base}/phien-ban`, { params: { page: pages.versions }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setVersions(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, pages.versions])
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${base}/lich-su`, { params: { page: pages.history }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setHistory(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, pages.history])

  async function mutate(event, upload = false) {
    event.preventDefault()
    if (submitting.current || blocked || !doc) return
    if (upload && (!file || file.size > 10485760 || file.size === 0 || !/\.(jpe?g|png|pdf)$/i.test(file.name))) { setError('Chọn JPG/JPEG, PNG hoặc PDF từ 1 byte đến 10 MB.'); return }
    if (!upload && canLyDo(action, doc) && !reason.trim()) { setError('Vui lòng nhập lý do cho học sinh xem.'); return }
    submitting.current = true; setBusy(true); setError('')
    try {
      if (upload) {
        const payload = new FormData()
        payload.append('file', file)
        payload.append('phien_ban_cap_nhat', String(doc.phien_ban_cap_nhat))
        await api.post(`${base}/phien-ban`, payload, { timeout: 120000 })
      } else {
        await api.patch(`${base}/thao-tac`, { thao_tac: action, phien_ban_cap_nhat: doc.phien_ban_cap_nhat,
          ...(canChiRoPhienBan(action) ? { phien_ban_giay_to_id: doc.phien_ban_hien_tai.id } : {}),
          ...(action === 'BAN_GIAY' ? { trang_thai_ban_giay: paper } : {}), noi_dung: reason.trim() || null, ghi_chu_noi_bo: note.trim() || null })
      }
      if (alive.current) onSaved(upload ? 'Đã tải phiên bản mới – chờ kiểm tra.' : 'Đã cập nhật giấy tờ và lưu lịch sử.')
    } catch (failure) {
      if (alive.current) {
        setError(loiDangKy(failure))
        // A timeout may follow a successful commit. Reload instead of blindly resubmitting.
        setBlocked(!failure.response || failure.response.status !== 422)
      }
    } finally { submitting.current = false; if (alive.current) setBusy(false) }
  }

  const canWrite = editable && !doc?.can_ra_soat_file_cu
  const manager = ['ADMIN', 'STAFF'].includes(role)
  const controlsDisabled = busy || blocked
  function fileButtons(version) {
    return <div className="dk-actions"><button className="btn btn-outline-primary btn-sm" onClick={() => getFile(version, true)}>Xem file</button><button className="btn btn-outline-primary btn-sm" onClick={() => getFile(version, false)}>Tải file</button></div>
  }
  return <section className="dk-subpanel gt-detail" aria-label="Chi tiết giấy tờ">
    <div className="dk-actions dk-heading"><h3 className="m-0">{doc?.loai_giay_to.ten_loai || 'Chi tiết giấy tờ'}</h3><button className="btn btn-outline-secondary" disabled={busy} onClick={onClose}>Đóng chi tiết</button></div>
    {error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" disabled={busy} onClick={() => onSaved()}>Tải lại giấy tờ</button></div>}
    {!doc ? <p role="status">{error ? 'Chưa tải được chi tiết.' : 'Đang tải chi tiết…'}</p> : <>
      <p>{doc.loai_giay_to.mo_ta}</p><p><strong>{trangThaiGiayTo[doc.trang_thai]}</strong> · Bản giấy: {trangThaiBanGiay[doc.trang_thai_ban_giay]}{doc.ngay_nhan_ban_giay && ` (${thoiDiem(doc.ngay_nhan_ban_giay)})`}</p>
      {doc.noi_dung_yeu_cau_bo_sung && <p className="dk-text"><strong>Yêu cầu bổ sung: </strong>{doc.noi_dung_yeu_cau_bo_sung}</p>}
      {doc.ly_do_khong_yeu_cau && <p className="dk-text"><strong>Lý do miễn: </strong>{doc.ly_do_khong_yeu_cau}</p>}
      {manager && doc.ghi_chu && <p className="dk-text"><strong>Ghi chú nội bộ: </strong>{doc.ghi_chu}</p>}
      {doc.can_ra_soat_file_cu && <div className="alert alert-warning">File cũ cần được người quản trị rà soát trước khi cập nhật.</div>}
      {doc.phien_ban_hien_tai ? <div className="mb-3"><h3>File hiện hành</h3><p>Phiên bản {doc.phien_ban_hien_tai.so_phien_ban} · {doc.phien_ban_hien_tai.ten_file_goc} · {trangThaiPhienBan[doc.phien_ban_hien_tai.trang_thai_duyet]}</p>{fileButtons(doc.phien_ban_hien_tai)}</div> : <p>Chưa có file được tải lên.</p>}
      <GiayToPreview preview={preview} onClose={() => setPreview(null)} />
      {canWrite && doc.trang_thai !== 'NOT_REQUIRED' && <form className="gt-form dk-subpanel" onSubmit={(event) => mutate(event, true)}><fieldset disabled={controlsDisabled}><legend className="h5">Tải phiên bản mới</legend>
        <label className="form-label" htmlFor={`gt-file-${doc.id}`}>JPG/JPEG, PNG hoặc PDF · tối đa 10 MB</label><input id={`gt-file-${doc.id}`} type="file" className="form-control" accept=".jpg,.jpeg,.png,.pdf" required onChange={(event) => setFile(event.target.files?.[0] || null)} />
        <p className="small text-muted mt-2">Ảnh tối đa 6000 px mỗi chiều và 24 triệu điểm ảnh. Phiên bản cũ được giữ lại; file mới cần được kiểm tra lại.</p><button className="btn btn-primary" disabled={!file}>{busy ? 'Đang lưu…' : 'Tải lên'}</button>
      </fieldset></form>}
      {canWrite && manager && <form className="gt-form dk-subpanel" onSubmit={mutate}><fieldset disabled={controlsDisabled}><legend className="h5">Xử lý giấy tờ</legend>
        <label className="form-label" htmlFor={`gt-action-${doc.id}`}>Thao tác</label><select id={`gt-action-${doc.id}`} className="form-select" required value={action} onChange={(event) => { setAction(event.target.value); setReason(''); setNote(''); setPaper('') }}><option value="">Chọn thao tác</option>{thaoTacChoPhep(doc).map((key) => <option key={key} value={key}>{thaoTacGiayTo[key]}</option>)}</select>
        {canChiRoPhienBan(action) && <p className="mt-2">Áp dụng cho phiên bản {doc.phien_ban_hien_tai.so_phien_ban}: {doc.phien_ban_hien_tai.ten_file_goc}.</p>}
        {action === 'BAN_GIAY' && <div className="mt-3"><label className="form-label" htmlFor={`gt-paper-${doc.id}`}>Trạng thái bản giấy</label><select id={`gt-paper-${doc.id}`} className="form-select" required value={paper} onChange={(event) => setPaper(event.target.value)}><option value="">Chọn trạng thái</option>{['CHUA_NHAN', 'DA_NHAN'].filter((key) => key !== doc.trang_thai_ban_giay).map((key) => <option key={key} value={key}>{trangThaiBanGiay[key]}</option>)}</select></div>}
        {action && <><label className="form-label mt-3" htmlFor={`gt-reason-${doc.id}`}>Nội dung / lý do cho học sinh xem{canLyDo(action, doc) ? ' *' : ' (không bắt buộc)'}</label><textarea id={`gt-reason-${doc.id}`} className="form-control" rows={3} maxLength={4000} required={canLyDo(action, doc)} value={reason} onChange={(event) => setReason(event.target.value)} />
          <label className="form-label mt-3" htmlFor={`gt-note-${doc.id}`}>Ghi chú nội bộ (học sinh không xem được)</label><textarea id={`gt-note-${doc.id}`} className="form-control" rows={2} maxLength={4000} value={note} onChange={(event) => setNote(event.target.value)} /><button className="btn btn-primary mt-3">{busy ? 'Đang lưu…' : 'Lưu xử lý'}</button></>}
      </fieldset></form>}
      <h3>Lịch sử phiên bản</h3>
      {!versions ? <p>Đang tải phiên bản…</p> : <>{!versions.items.length ? <p>Chưa có phiên bản.</p> : <ol className="dk-history">{versions.items.map((version) => <li key={version.id}><strong>Phiên bản {version.so_phien_ban}{doc.phien_ban_hien_tai?.id === version.id ? ' · Hiện hành' : ''}</strong><p>{version.ten_file_goc} · {(version.kich_thuoc / 1024).toFixed(1)} KB · {thoiDiem(version.created_at)}<br />{trangThaiPhienBan[version.trang_thai_duyet]}{version.duyet_luc && ` · ${thoiDiem(version.duyet_luc)}`}</p>{version.ly_do_tu_choi && <p className="dk-text">Lý do từ chối: {version.ly_do_tu_choi}</p>}{fileButtons(version)}</li>)}</ol>}<RegistrationPagination pagination={versions.pagination} onPage={(page) => { setVersions(null); setPages({ ...pages, versions: page }) }} /></>}
      <h3>Lịch sử xử lý</h3>
      {!history ? <p>Đang tải lịch sử…</p> : <>{!history.items.length ? <p>Chưa có thay đổi.</p> : <ol className="dk-history">{history.items.map((event) => <li key={event.id}><strong>{thaoTacGiayTo[event.su_kien]}</strong> · {thoiDiem(event.created_at)}{manager && ` · Tài khoản #${event.nguoi_thuc_hien_id}`}<p>{trangThaiGiayTo[event.trang_thai_truoc]} → {trangThaiGiayTo[event.trang_thai_sau]}</p>{event.su_kien === 'BAN_GIAY' && <p>Bản giấy: {trangThaiBanGiay[event.ban_giay_truoc]} → {trangThaiBanGiay[event.ban_giay_sau]}{event.ngay_nhan_sau && ` · Nhận ${thoiDiem(event.ngay_nhan_sau)}`}</p>}{event.noi_dung_cong_khai && <p className="dk-text">{event.noi_dung_cong_khai}</p>}{manager && event.ghi_chu_noi_bo && <p className="dk-text text-muted">Nội bộ: {event.ghi_chu_noi_bo}</p>}</li>)}</ol>}<RegistrationPagination pagination={history.pagination} onPage={(page) => { setHistory(null); setPages({ ...pages, history: page }) }} /></>}
    </>}
  </section>
}
