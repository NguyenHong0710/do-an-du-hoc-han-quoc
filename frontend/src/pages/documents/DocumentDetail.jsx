import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { RegistrationPagination } from '../registrations/DangKyTruongPanel.jsx'
import { loiDangKy, thoiDiem } from '../registrations/dangKyTruong.js'
import { canChiRoPhienBan, canLyDo, thaoTacChoPhep, thaoTacGiayTo, trangThaiBanGiay, trangThaiPhienBan } from './giayTo.js'
import { GiayToPreview } from './fileGiayTo.jsx'
import { useGiayToFiles } from './useGiayToFiles.js'
import { mainStatus } from './buoc03View.js'
import ScanVersionFiles from './ScanVersionFiles.jsx'
import ScanFilesInput from './ScanFilesInput.jsx'
import ScanUploadFooter from './ScanUploadFooter.jsx'

export default function DocumentDetail({ base, role, editable, allowManagerUpload = false, onUploaded, onSaved, workflowReady, tab, loadHistory, initialAction, controls }) {
  const admin = useAdminDocumentUI()
  const [doc, setDoc] = useState(null)
  const [versions, setVersions] = useState(null)
  const [history, setHistory] = useState(null)
  const [pages, setPages] = useState({ versions: 1, history: 1 })
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const [blocked, setBlocked] = useState(false)
  const [files, setFiles] = useState([])
  const [action, setAction] = useState(initialAction || '')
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
  }, [base, revision])
  useEffect(() => {
    if (!loadHistory) return
    const controller = new AbortController()
    api.get(`${base}/phien-ban`, { params: { page: pages.versions }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setVersions(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, pages.versions, loadHistory, revision])
  useEffect(() => {
    if (!loadHistory) return
    const controller = new AbortController()
    api.get(`${base}/lich-su`, { params: { page: pages.history }, signal: controller.signal }).then(({ data }) => { if (!controller.signal.aborted) setHistory(data.data) })
      .catch((failure) => { if (!controller.signal.aborted) setError(loiDangKy(failure)) })
    return () => controller.abort()
  }, [base, pages.history, loadHistory, revision])

  async function mutate(event, upload = false) {
    event.preventDefault()
    if (submitting.current || blocked || controls.stale || !doc) return
    if (upload && !canUpload) return
    if (upload && (!files.length || files.length > 20 || files.reduce((n, file) => n + file.size, 0) > 10485760 || files.some(file => file.size === 0 || !/\.(jpe?g|png|pdf)$/i.test(file.name)))) { setError('Chọn JPG/JPEG, PNG hoặc PDF từ 1 byte đến 10 MB.'); return }
    if (!upload && canLyDo(action, doc) && !reason.trim()) { setError('Vui lòng nhập lý do cho học sinh xem.'); return }
    submitting.current = true; setBusy(true); controls.setBusy(true); setError('')
    let uploaded = false
    try {
      if (upload) {
        const payload = new FormData()
        files.forEach(file => payload.append(files.length === 1 ? 'file' : 'files[]', file))
        payload.append('phien_ban_cap_nhat', String(doc.phien_ban_cap_nhat))
        const response = await api.post(`${base}/phien-ban`, payload, { timeout: 120000 })
        uploaded = true
        if (allowManagerUpload && alive.current) {
          setDoc(response.data.data); setFiles([]); setAction(''); setPreview(null); controls.clearDirty()
          const message = 'Đã tải phiên bản mới – chờ duyệt. Phiên bản cũ được giữ nguyên.'
          await onUploaded(message)
          if (alive.current) { setPages({ versions: 1, history: 1 }); setRevision(value => value + 1); setNotice(message) }
        }
      } else {
        await api.patch(`${base}/thao-tac`, { thao_tac: action, phien_ban_cap_nhat: doc.phien_ban_cap_nhat,
          ...(canChiRoPhienBan(action) ? { phien_ban_giay_to_id: doc.phien_ban_hien_tai.id } : {}),
          ...(action === 'BAN_GIAY' ? { trang_thai_ban_giay: paper } : {}), noi_dung: reason.trim() || null, ghi_chu_noi_bo: note.trim() || null })
      }
      if (alive.current && !(upload && allowManagerUpload)) onSaved(upload ? 'Đã tải phiên bản mới – chờ kiểm tra.' : 'Đã cập nhật giấy tờ và lưu lịch sử.')
    } catch (failure) {
      if (alive.current) {
        setError(uploaded ? 'File đã được lưu nhưng chưa tải được dữ liệu mới. Hãy tải lại giấy tờ để kiểm tra; không gửi lại file.' : loiDangKy(failure))
        // A timeout may follow a successful commit. Reload instead of blindly resubmitting.
        setBlocked(uploaded || !failure.response || failure.response.status !== 422)
        if (uploaded || failure.response?.status !== 422) controls.blockWrites()
      }
    } finally { controls.setBusy(false); submitting.current = false; if (alive.current) setBusy(false) }
  }

  const canWrite = editable && !doc?.can_ra_soat_file_cu && doc?.yeu_cau_nop === true && (role !== 'STUDENT' || doc.tiep_nhan?.da_yeu_cau_nop || doc.trang_thai === 'NEEDS_SUPPLEMENT')
  const manager = ['ADMIN', 'STAFF'].includes(role)
  const canUpload = (canWrite || (allowManagerUpload && manager && doc?.can_tai_file === true)) && doc?.trang_thai !== 'NOT_REQUIRED'
  const controlsDisabled = busy || blocked || controls.stale
  function chooseAction(next) {
    controls.guard(() => { setAction(next); setReason(''); setNote(''); setPaper(''); setFiles([]) })
  }
  const fileButtons = version => <ScanVersionFiles version={version} getFile={getFile} />
  return <section className="gt-detail" aria-label="Chi tiết giấy tờ">
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" disabled={busy} onClick={controls.reload}>Tải lại giấy tờ</button></div>}
    {!doc ? <p role="status">{error ? 'Chưa tải được chi tiết.' : 'Đang tải chi tiết…'}</p> : <>
      {tab === 'file' && <GiayToPreview preview={preview} onClose={() => setPreview(null)} />}
      {tab === 'file' && <><div className={admin ? 'hp-doc-info' : undefined}><dl className="hp-doc-fields">{doc.loai_giay_to.mo_ta && <div><dt>Mô tả</dt><dd>{doc.loai_giay_to.mo_ta}</dd></div>}<div><dt>Trạng thái duyệt</dt><dd><span className={'b03-badge hp-file-state state-' + doc.trang_thai}>{mainStatus(doc)}</span></dd></div></dl>
      {doc.noi_dung_yeu_cau_bo_sung && <p className="dk-text"><strong>Yêu cầu bổ sung: </strong>{doc.noi_dung_yeu_cau_bo_sung}</p>}
      {doc.ly_do_khong_yeu_cau && <p className="dk-text"><strong>Lý do miễn: </strong>{doc.ly_do_khong_yeu_cau}</p>}
      {manager && doc.ghi_chu && <p className="dk-text"><strong>Ghi chú nội bộ: </strong>{doc.ghi_chu}</p>}
      {doc.can_ra_soat_file_cu && <div className="alert alert-warning">File cũ cần được người quản trị rà soát trước khi cập nhật.</div>}
      </div><div className={admin ? 'hp-doc-files' : undefined}>
      {doc.phien_ban_hien_tai ? <div className="mb-3"><h3>File hiện hành</h3><div className="hp-doc-file-meta"><span>Phiên bản {doc.phien_ban_hien_tai.so_phien_ban} · {doc.phien_ban_hien_tai.files?.length || 1} file</span><span className={'b03-badge hp-file-state state-' + doc.phien_ban_hien_tai.trang_thai_duyet}>{trangThaiPhienBan[doc.phien_ban_hien_tai.trang_thai_duyet]}</span></div>{fileButtons(doc.phien_ban_hien_tai)}</div> : <p>Chưa nộp · Chưa có file được tải lên.</p>}
      {(canWrite || canUpload) && <div className="b03-file-actions" aria-label="Thao tác giấy tờ">
        {canUpload && <button type="button" className="btn btn-outline-primary btn-sm" disabled={controlsDisabled} aria-pressed={action === 'UPLOAD'} onClick={() => chooseAction('UPLOAD')}>{manager ? 'Tải file lên' : 'Tải file scan'}</button>}
        {canWrite && manager && thaoTacChoPhep(doc).filter(key => !['BAN_GIAY', 'MIEN', 'BO_MIEN', 'XU_LY'].includes(key)).map(key => <button type="button" key={key} className="btn btn-outline-primary btn-sm" disabled={controlsDisabled} aria-pressed={action === key} onClick={() => chooseAction(key)}>{thaoTacGiayTo[key]}</button>)}
      </div>}
      {allowManagerUpload && doc.ly_do_khoa_tai_file && <p className="small text-muted">{doc.ly_do_khoa_tai_file}</p>}
      {canUpload && action === 'UPLOAD' && <form key={action} id={`single-scan-${doc.id}`} className="gt-form dk-subpanel scan-upload-form" onSubmit={(event) => mutate(event, true)}><fieldset disabled={controlsDisabled}><legend className="h5">{manager ? 'Tải file thay học viên' : 'Tải file scan'}</legend>
        <ScanFilesInput id={`gt-file-${doc.id}`} files={files} onChange={setFiles} disabled={controlsDisabled} />
        <ScanUploadFooter target={controls.footerTarget} form={`single-scan-${doc.id}`} disabled={controlsDisabled} busy={busy} count={files.length?1:0} single/>
      </fieldset></form>}
      {canWrite && manager && thaoTacChoPhep(doc).includes(action) && (!workflowReady || action !== 'BAN_GIAY') && <form key={action} className="gt-form dk-subpanel" onSubmit={mutate}><fieldset disabled={controlsDisabled}><legend className="h5">{thaoTacGiayTo[action]}</legend>
        {canChiRoPhienBan(action) && <p className="mt-2">Áp dụng cho phiên bản {doc.phien_ban_hien_tai.so_phien_ban}: {doc.phien_ban_hien_tai.ten_file_goc}.</p>}
        {action === 'BAN_GIAY' && <div className="mt-3"><label className="form-label" htmlFor={`gt-paper-${doc.id}`}>Trạng thái bản giấy</label><select id={`gt-paper-${doc.id}`} className="form-select" required value={paper} onChange={(event) => setPaper(event.target.value)}><option value="">Chọn trạng thái</option>{['CHUA_NHAN', 'DA_NHAN'].filter((key) => key !== doc.trang_thai_ban_giay).map((key) => <option key={key} value={key}>{trangThaiBanGiay[key]}</option>)}</select></div>}
        {action && <><label className="form-label mt-3" htmlFor={`gt-reason-${doc.id}`}>Nội dung / lý do cho học sinh xem{canLyDo(action, doc) ? ' *' : ' (không bắt buộc)'}</label><textarea id={`gt-reason-${doc.id}`} className="form-control" rows={3} maxLength={4000} required={canLyDo(action, doc)} value={reason} onChange={(event) => setReason(event.target.value)} />
          <label className="form-label mt-3" htmlFor={`gt-note-${doc.id}`}>Ghi chú nội bộ (học sinh không xem được)</label><textarea id={`gt-note-${doc.id}`} className="form-control" rows={2} maxLength={4000} value={note} onChange={(event) => setNote(event.target.value)} /><button className="btn btn-primary mt-3">{busy ? 'Đang lưu…' : 'Lưu xử lý'}</button></>}
      </fieldset></form>}
      </div></>}
      {tab === 'history' && <><div className={admin ? 'hp-doc-history-group' : undefined}><h3>Lịch sử file</h3>
      {!versions ? <p>Đang tải phiên bản…</p> : <>{!versions.items.length ? <p>Chưa có phiên bản.</p> : <ol className="dk-history">{versions.items.map(version => <li key={version.id}><strong>Bộ scan {version.so_phien_ban} · {trangThaiPhienBan[version.trang_thai_duyet]}</strong><p>{version.nguoi_tai_len || 'HP'} · {thoiDiem(version.created_at)}</p>{version.ly_do_tu_choi && <p>Lý do từ chối: {version.ly_do_tu_choi}</p>}{fileButtons(version)}</li>)}</ol>}<RegistrationPagination pagination={versions.pagination} onPage={page => { setVersions(null); setPages({ ...pages, versions: page }) }} /></>}
      </div><div className={admin ? 'hp-doc-history-group' : undefined}><h3>Lịch sử xử lý</h3>
      {!history ? <p>Đang tải lịch sử…</p> : <>{!history.items.length ? <p>Chưa có thay đổi.</p> : <ol className="dk-history">{history.items.filter(event => !['LUU_DANH_SACH','CHON_YEU_CAU','CAU_HINH','TAI_LEN','XU_LY','MIEN','BO_MIEN'].includes(event.su_kien)).map(event => <li key={event.id}><strong>{event.mo_ta || thaoTacGiayTo[event.su_kien]}</strong><p>{event.nguoi_thuc_hien || 'HP'} · {thoiDiem(event.created_at)}</p>{(event.noi_dung_cong_khai || (manager && event.ghi_chu_noi_bo)) && <details><summary>Ghi chú</summary>{event.noi_dung_cong_khai && <p className="dk-text">{event.noi_dung_cong_khai}</p>}{manager && event.ghi_chu_noi_bo && !/dữ liệu thử nghiệm|sha256|giay_to_ho_so/i.test(event.ghi_chu_noi_bo) && <p className="dk-text">{event.ghi_chu_noi_bo}</p>}</details>}</li>)}</ol>}<RegistrationPagination pagination={history.pagination} onPage={page => { setHistory(null); setPages({ ...pages, history: page }) }} /></>}
      </div></>}
    </>}
  </section>
}
