import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import { chuyenTrangThai, hoSoApi, hoSoPath, trangThaiHoSo } from './hoSo.js'
import './ho-so.css'
import DangKyTruongPanel from '../registrations/DangKyTruongPanel.jsx'
import GiayToHoSoPanel from '../documents/GiayToHoSoPanel.jsx'
import { DossierOverview, DossierTimeline } from './HoSoProgress.jsx'
import DossierJournal from '../timeline/DossierJournal.jsx'
import { useDossierProgress } from './useDossierProgress.js'
import './ho-so-detail.css'
import './dossier-info.css'
import DossierInfo from './DossierInfo.jsx'
import HopDongPanel from '../contracts/HopDongPanel.jsx'

export default function HoSoChiTiet() {
  const { id } = useParams()
  return <Detail key={id} id={id} />
}

function Detail({ id }) {
  const { state, hash } = useLocation()
  const progress = useDossierProgress(id)
  const schoolReady = progress.data?.buoc_02?.san_sang === true
  const hashTab = hash === '#trang-thai-ho-so' ? 'info' : hash === '#hop-dong-thanh-toan' ? 'contract' : hash === '#giay-to-ho-so' ? 'documents' : hash === '#dang-ky-truong' && !schoolReady ? 'registrations' : 'progress'
  const [view, setView] = useState({ tab: hashTab, hash })
  const requestedTab = view.hash === hash ? view.tab : hashTab
  const tab = schoolReady && requestedTab === 'registrations' ? 'progress' : requestedTab
  const [visitedTabs, setVisitedTabs] = useState(() => new Set([tab]))
  // Keep a visited panel mounted so switching tabs preserves drafts and subscriptions.
  // Also handle direct hash navigation without mounting every hidden panel.
  if (!visitedTabs.has(tab)) setVisitedTabs(new Set([...visitedTabs, tab]))
  const tabsRef = useRef(null)
  const tabs = [['progress', 'Tiến độ'], ['documents', 'Giấy tờ'], ['contract', 'Hợp đồng & Thanh toán'], ...(!schoolReady ? [['registrations', 'Đăng ký trường']] : []), ['history', 'Nhật ký hồ sơ'], ['info', 'Thông tin & trạng thái']]
  function activate(next, focus = false) {
    setView({ tab: next, hash })
    if (focus) tabsRef.current?.querySelector('[data-tab="' + next + '"]')?.focus({ preventScroll: true })
  }
  function tabKeys(event) {
    const current = tabs.findIndex(([key]) => key === tab)
    const next = event.key === 'ArrowRight' ? (current + 1) % tabs.length : event.key === 'ArrowLeft' ? (current - 1 + tabs.length) % tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : null
    if (next !== null) { event.preventDefault(); activate(tabs[next][0], true) }
  }
  const [file, setFile] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [notice, setNotice] = useState(state?.notice || '')
  useEffect(() => {
    const controller = new AbortController()
    api.get(`${hoSoApi}/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setFile(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy hồ sơ.' : 'Không tải được hồ sơ.') })
    return () => controller.abort()
  }, [id, revision])
  function reload() { setFile(null); setError(''); setRevision((current) => current + 1); progress.reload() }
  return <section className="ho-so-admin dossier-dashboard hp-dossier-detail">
    <ManagementPageTitle>Chi tiết hồ sơ du học</ManagementPageTitle>
    <header className="dossier-header">
      <Link className="dossier-back" to={hoSoPath}><span aria-hidden="true">←</span> Danh sách hồ sơ</Link>
      <div className="dossier-identity">
        <span className="dossier-avatar" aria-hidden="true">{file?.hoc_sinh?.ho_ten?.trim().split(/\s+/).slice(-2).map(word => word[0]).join('').toLocaleUpperCase('vi-VN') || 'HP'}</span>
        <div className="dossier-identity-text">
          <h2>{file ? <Link to={'/admin/hoc-sinh/' + file.hoc_sinh_id}>{file.hoc_sinh.ho_ten}</Link> : 'Chi tiết hồ sơ'}</h2>
          {file && <>
            <p className="dossier-code">Mã hồ sơ: <strong>{file.ma_ho_so}</strong></p>
            <div className="dossier-person"><span><AdminIcon name="staff" /> Phụ trách: <strong>{file.nhan_vien?.ho_ten || 'Chưa phân công'}</strong></span><span className={'dossier-state dossier-state-' + file.trang_thai}>{trangThaiHoSo[file.trang_thai]}</span></div>
          </>}
        </div>
      </div>
      {file && file.trang_thai !== 'DA_HUY' && <Link className="btn btn-primary dossier-edit" to={hoSoPath + '/' + id + '/sua'}><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="m15 5 4 4M4 20l5-1L20 8a2.8 2.8 0 0 0-4-4L5 15l-1 5Z" /></svg>Chỉnh sửa hồ sơ</Link>}
    </header>
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={reload}>Thử lại</button></div>
      : !file ? <p role="status">Đang tải hồ sơ…</p> : <>
        <DossierOverview progress={progress} />
        <div className="dossier-workspace">
          <div className="dossier-tabs" role="tablist" aria-label="Các mục hồ sơ" ref={tabsRef} onKeyDown={tabKeys}>{tabs.map(([key, label]) => <button type="button" role="tab" key={key} id={`dossier-tab-${key}`} data-tab={key} aria-selected={tab === key} aria-controls={`dossier-panel-${key}`} tabIndex={tab === key ? 0 : -1} onClick={() => activate(key)}><AdminIcon name={{ progress: 'overview', documents: 'folder', contract: 'content', registrations: 'school', history: 'refresh', info: 'students' }[key]} />{label}</button>)}</div>
          <div className="dossier-tab-content" role="tabpanel" id="dossier-panel-progress" aria-labelledby="dossier-tab-progress" hidden={tab !== 'progress'} tabIndex={0}>
            {visitedTabs.has('progress') && <DossierTimeline key={`${file.id}-${file.trang_thai}-${file.nhan_vien_id}`} hoSoId={file.id} progress={progress} onHistory={() => activate('history', true)} onOfficialChanged={() => setRevision(current => current + 1)} />}
          </div>
          <div className="dossier-tab-content" role="tabpanel" id="dossier-panel-documents" aria-labelledby="dossier-tab-documents" hidden={tab !== 'documents'} tabIndex={0}>
            {visitedTabs.has('documents') && <GiayToHoSoPanel adminPresentation embedded key={`giay-to-${file.id}-${file.trang_thai}-${file.nhan_vien_id}`} hoSoId={file.id} />}
          </div>
          {!schoolReady && <div className="dossier-tab-content" role="tabpanel" id="dossier-panel-registrations" aria-labelledby="dossier-tab-registrations" hidden={tab !== 'registrations'} tabIndex={0}>
            {visitedTabs.has('registrations') && <DangKyTruongPanel embedded key={`${file.id}-${file.trang_thai}-${file.nhan_vien_id}`} hoSoId={file.id} onOfficialChanged={() => setRevision(current => current + 1)} />}
          </div>}
          <div className="dossier-tab-content" role="tabpanel" id="dossier-panel-history" aria-labelledby="dossier-tab-history" hidden={tab !== 'history'} tabIndex={0}>
            {visitedTabs.has('history') && <DossierJournal hoSoId={file.id} />}
          </div>
          <div className="dossier-tab-content" role="tabpanel" id="dossier-panel-contract" aria-labelledby="dossier-tab-contract" hidden={tab !== 'contract'} tabIndex={0}>
            {tab === 'contract' && <HopDongPanel key={`${file.id}-${file.trang_thai}`} hoSoId={file.id} />}
          </div>
          <div className="dossier-tab-content hp-info-tab" role="tabpanel" id="dossier-panel-info" aria-labelledby="dossier-tab-info" hidden={tab !== 'info'} tabIndex={0}>
            {visitedTabs.has('info') && <>
            {(file.so_buoc_tien_do !== 18 || !file.so_giay_to) && <div className="alert alert-warning">Hồ sơ chưa đủ dữ liệu khởi tạo. Cần rà soát danh sách giấy tờ và tiến độ.</div>}
            {!file.nhan_vien?.du_dieu_kien && <div className="alert alert-warning">Nhân viên phụ trách hiện tại không đủ điều kiện hoặc chưa được phân công. Hãy chọn nhân viên đang làm việc, tài khoản hoạt động trước khi mở lại.</div>}
            <StatusForm key={`${revision}-${file.trang_thai}`} file={file} onSaved={updated => { setFile(updated); setNotice(`Đã chuyển hồ sơ sang “${trangThaiHoSo[updated.trang_thai]}”.`); progress.reload() }} reload={reload} />
            <DossierInfo file={file}/>
            </>}

          </div>
        </div>
      </>}
  </section>
}

function StatusForm({ file, onSaved, reload }) {
  const options = chuyenTrangThai[file.trang_thai]
  const [next, setNext] = useState('')
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [conflict, setConflict] = useState(false)
  const submitting = useRef(false)
  const reasonRequired = ['TAM_DUNG', 'DA_DONG', 'DA_HUY'].includes(next)
  async function save(event) {
    event.preventDefault()
    if (submitting.current || conflict) return
    if (reasonRequired && !reason.trim()) {
      setError('Vui lòng nhập lý do tạm dừng, đóng hoặc hủy hồ sơ.')
      return
    }
    if (!window.confirm(`Chuyển hồ sơ ${file.ma_ho_so} sang “${trangThaiHoSo[next]}”?${next === 'DA_HUY' ? ' Hồ sơ đã hủy không thể mở lại.' : ''}`)) return
    submitting.current = true
    setBusy(true)
    setError('')
    try {
      const { data } = await api.patch(`${hoSoApi}/${file.id}/trang-thai`, { trang_thai: next, trang_thai_hien_tai: file.trang_thai, ly_do: reason.trim() || null })
      onSaved(data.data)
    } catch (failure) {
      setConflict(failure.response?.status === 409)
      const details = failure.response?.data
      setError(Object.values(details?.errors || {}).flat().join(' ') || details?.message || 'Không xác nhận được kết quả cập nhật. Hãy tải lại hồ sơ.')
    } finally { submitting.current = false; setBusy(false) }
  }
  return <section className="hp-info-card hp-info-status" aria-labelledby="hp-info-status-title">
    <header className="hp-info-heading"><div><h2 id="hp-info-status-title"><AdminIcon name="overview"/>Quản lý trạng thái</h2><div className="hp-info-current"><span>Trạng thái hiện tại</span><span className={`hp-info-status-badge hp-info-state-${file.trang_thai}`}>{trangThaiHoSo[file.trang_thai]}</span></div></div><button type="button" className="btn btn-outline-primary" disabled={busy} onClick={reload}><AdminIcon name="refresh"/>Tải lại hồ sơ</button></header>
    {error && <div className="alert alert-danger" role="alert">{error}</div>}
    {!options.length ? <p className="hp-info-readonly">Hồ sơ đã hủy chỉ được tra cứu, không thể mở lại.</p> : <form onSubmit={save} className="hp-info-status-form">
      <div className="hp-info-status-select"><label className="form-label" htmlFor="ho-so-next">Chuyển sang</label><select id="ho-so-next" className="form-select" value={next} required disabled={busy || conflict} onChange={(event) => setNext(event.target.value)}><option value="">Chọn trạng thái</option>{options.map((key) => <option key={key} value={key}>{trangThaiHoSo[key]}</option>)}</select></div>
      {next && <div className="hp-info-status-reason"><label className="form-label" htmlFor="ho-so-reason">{reasonRequired ? 'Lý do thay đổi trạng thái *' : 'Lý do mở lại (không bắt buộc)'}</label><textarea id="ho-so-reason" className="form-control" rows={2} maxLength={4000} required={reasonRequired} disabled={busy || conflict} value={reason} onChange={(event) => setReason(event.target.value)} /></div>}
      <div className="hp-info-status-actions"><button className="btn btn-primary" disabled={busy || conflict || !next}>{busy ? 'Đang cập nhật…' : 'Cập nhật trạng thái'}</button></div>
    </form>}
    <p className="hp-info-footnote"><AdminIcon name="info"/><span>Trạng thái hành chính không phải tiến độ xử lý. Đã đóng không có nghĩa đã hoàn thành các giai đoạn và giấy tờ.</span></p>
  </section>
}
