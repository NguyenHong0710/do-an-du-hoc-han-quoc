
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import './hop-dong.css'
import './contract-workspace.css'
import './contract-documents.css'
import { ContractDocuments, ContractFilePreview, contractKinds as kinds, contractVersions } from './ContractDocuments.jsx'
import DocumentIcon from '../documents/DocumentIcon.jsx'
import { money } from './ContractPresentation.jsx'
import ThanhToanPanel from './ThanhToanPanel.jsx'

const states = { NHAP: 'Nháp', CHO_HOC_VIEN: 'Chờ học viên ký', CHO_KIEM_TRA: 'Chờ kiểm tra bản học viên ký', CAN_NOP_LAI: 'Cần học viên nộp lại', CHO_HP_KY: 'Chờ HP ký', CHO_ADMIN: 'Chờ Admin xác nhận', HOAN_TAT: 'Đã hoàn tất ký hai bên' }
const date = value => value ? new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`).toLocaleString('vi-VN') : '—'
const failureMessage = error => Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || 'Chưa xác nhận được kết quả. Hãy tải lại trước khi thử lại.'

export default function HopDongPanel({ hoSoId }) {
  const { user } = useAuth()
  const [data, setData] = useState(null)
  const [revision, setRevision] = useState(0)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const [stale, setStale] = useState(false)
  const [creating, setCreating] = useState(false)
  const [preview, setPreview] = useState(null)
  const submitting = useRef(false)
  const base = `/ho-so-du-hoc/${hoSoId}/hop-dong`

  useEffect(() => {
    const controller = new AbortController()
    api.get(base, { signal: controller.signal }).then(response => {
      if (!controller.signal.aborted) { setData(response.data.data); setStale(false) }
    }).catch(error => { if (!controller.signal.aborted) { setData(null); setError(failureMessage(error)) } })
    return () => controller.abort()
  }, [base, revision])

  function reload() { setCreating(false); setError(''); setMessage(''); setData(null); setRevision(v => v + 1) }

  async function mutate(path, payload, success) {
    if (submitting.current || stale) return
    submitting.current = true; setBusy(true); setError(''); setMessage('')
    try {
      await api.post(`${base}${path}`, payload)
      setCreating(false); setMessage(success); setData(null); setRevision(v => v + 1)
      window.dispatchEvent(new Event('hp:notifications-changed'))
    } catch (error) { setError(failureMessage(error)); setStale(true) }
    finally { submitting.current = false; setBusy(false) }
  }

  async function download(contract, version, index, name) {
    try {
      const response = await api.get(`${base}/${contract.id}/tep/${version.id}/${index}`, { responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const link = document.createElement('a'); link.href = url; link.download = name; link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch { setError('Không tải được file. Vui lòng kiểm tra quyền truy cập hoặc tải lại hồ sơ.') }
  }

  const current = data?.items?.find(contract => Number(contract.id) === Number(data.hop_dong_hien_tai_id)) || data?.items?.[0]
  const showCreation = user.role === 'ADMIN' && data?.co_the_ghi && current?.trang_thai !== 'HOAN_TAT'
  const previous = data?.items?.filter(contract => contract.id !== current?.id) || []
  const hasOldVersions = current && Object.keys(kinds).some(kind => contractVersions(current, kind).length > 1)
  const writable = data?.co_the_ghi && !busy && !stale

  return <section className="hp-contract hp-contract-workspace" aria-label="Hợp đồng & Thanh toán">
    <header className="hp-contract-heading hp-finance-heading"><h2>Hợp đồng & Thanh toán</h2><button type="button" className="btn btn-outline-primary" onClick={reload} disabled={busy}><DocumentIcon name="refresh"/>Tải lại</button></header>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    {stale && <p role="status">Vui lòng tải lại để kiểm tra kết quả trước khi tiếp tục.</p>}
    {message && <p role="status" className="alert alert-success">{message}</p>}
    {!data ? <p role="status">{error ? 'Không tải được thông tin hợp đồng.' : 'Đang tải hợp đồng…'}</p> : !data.san_sang ? <p role="status">Hợp đồng & Thanh toán chưa được mở trên hệ thống này.</p> : <ThanhToanPanel hoSoId={hoSoId} embedded>
      <section className="hp-contract-section hp-contract-compact" aria-label="Hợp đồng">
        <header className="hp-contract-heading"><div className="hp-contract-title"><h3><DocumentIcon name="document"/>Hợp đồng</h3>{current && <ContractStatus state={current.trang_thai}/>}</div>
          {showCreation && <button type="button" className="btn btn-primary" disabled={!writable || data.co_the_tao_luot_ky !== true} onClick={() => setCreating(true)}>{current ? 'Tạo & gửi lượt ký mới' : 'Tạo và gửi hợp đồng'}</button>}
        </header>
        {!current && <p className="hp-finance-empty">Chưa có hợp đồng được gửi.</p>}
        {current && <Contract key={`${current.id}-${current.phien_ban}`} contract={current} user={user}
          writable={writable && Number(data.hop_dong_hien_tai_id) === current.id} mutate={mutate} download={download} onPreview={setPreview}/>}
        {(hasOldVersions || previous.length > 0) && <details className="hp-contract-signing-history">
          <summary>Lịch sử ký hợp đồng</summary>
          {hasOldVersions && <section className="hp-contract-history-entry"><h4>Lượt ký {current.luot_ky} · Phiên bản trước</h4><ContractDocuments contract={current} versions="old" download={download} onPreview={setPreview}/></section>}
          {previous.map(contract => <details className="hp-contract-history-entry" key={contract.id}>
            <summary>Lượt ký {contract.luot_ky} · {contract.so_hop_dong} <ContractStatus state={contract.trang_thai}/></summary>
            <p className="hp-finance-muted">{money(contract.tong_usd)} USD · Hoàn tất ký: {date(contract.hoan_tat_luc)}</p>
            <ContractDocuments contract={contract} versions="all" download={download} onPreview={setPreview}/>
          </details>)}
        </details>}
        {showCreation && data.ly_do_khoa_tao_luot_ky && <p role="status" className="hp-finance-muted">{data.ly_do_khoa_tao_luot_ky}</p>}
      </section>
      {creating && showCreation && <ContractModal busy={busy} onClose={() => setCreating(false)} title={current ? 'Tạo & gửi lượt ký mới' : 'Tạo và gửi hợp đồng'}>
        {current && <p className="hp-finance-muted">Lượt ký mới giữ nguyên các bản cũ. Học viên phải ký lại đúng nội dung mới.</p>}
        {error && <p role="alert" className="alert alert-danger">{error}</p>}
        {stale && <button type="button" className="btn btn-outline-primary" onClick={reload}>Tải lại để kiểm tra</button>}
        <CreateContract key={revision} current={current} currentId={data.hop_dong_hien_tai_id} disabled={!writable || data.co_the_tao_luot_ky !== true} mutate={mutate}/>
      </ContractModal>}
      {preview && <ContractFilePreview key={`${preview.contract.id}-${preview.version.id}-${preview.index}`} base={base} selection={preview} download={download} onClose={() => setPreview(null)}/>}
    </ThanhToanPanel>}
  </section>
}

function ContractStatus({ state }) {
  return <span className={`hp-finance-badge hp-contract-status is-${state === 'HOAN_TAT' ? 'green' : state === 'CAN_NOP_LAI' ? 'orange' : 'blue'}`}>
    {state === 'HOAN_TAT' && <DocumentIcon name="check"/>}{states[state]}
  </span>
}
function ContractModal({ title, busy, onClose, children }) {
  const dialog = useRef(null)
  useEffect(() => {
    const element = dialog.current, opener = document.activeElement, overflow = document.body.style.overflow
    element.showModal(); document.body.style.overflow = 'hidden'
    return () => { element.close(); document.body.style.overflow = overflow; if (opener?.isConnected) opener.focus() }
  }, [])
  return <dialog ref={dialog} className="hp-contract-modal" aria-labelledby="hp-contract-modal-title" onCancel={event => { event.preventDefault(); if (!busy) onClose() }}>
    <header className="hp-contract-heading"><h3 id="hp-contract-modal-title">{title}</h3><button type="button" className="btn btn-outline-primary" disabled={busy} onClick={onClose} aria-label="Đóng form hợp đồng">Đóng</button></header>{children}
  </dialog>
}

function Contract({ contract, user, writable, mutate, download, onPreview }) {
  const [reason, setReason] = useState('')
  const student = user.role === 'STUDENT'
  const uploadKind = student ? (['CHO_HOC_VIEN', 'CAN_NOP_LAI'].includes(contract.trang_thai) ? 'HOC_VIEN_KY' : null)
    : ['CHO_HP_KY', 'CHO_ADMIN'].includes(contract.trang_thai) ? 'HAI_BEN_KY' : null

  // Giữ nút gửi cho hợp đồng Nháp cũ; hợp đồng mới được gửi ngay khi tạo.
  const actions = student ? [] : contract.trang_thai === 'NHAP' ? [['GUI', 'Gửi hợp đồng cho học viên']]
    : contract.trang_thai === 'CHO_KIEM_TRA' ? [['DUYET_HOC_VIEN', 'Chấp nhận bản học viên ký'], ['YEU_CAU_LAI', 'Yêu cầu học viên nộp lại']]
      : contract.trang_thai === 'CHO_ADMIN' && user.role === 'ADMIN' ? [['XAC_NHAN', 'Xác nhận hoàn tất ký hai bên'], ['TRA_HP', 'Yêu cầu HP bổ sung']] : []

  function act(action, label) {
    if (['YEU_CAU_LAI', 'TRA_HP'].includes(action) && !reason.trim()) return
    if (!window.confirm(`${label}?${action === 'XAC_NHAN' ? ' Xác nhận đã kiểm tra đầy đủ trang và chữ ký hai bên.' : ''}`)) return
    mutate(`/${contract.id}/thao-tac`, { phien_ban: contract.phien_ban, thao_tac: action, ly_do: reason }, 'Đã cập nhật hợp đồng và lưu lịch sử.')
  }

  return <article className="hp-signing-round hp-current-contract" aria-label="Hợp đồng hiện tại">
    <p className="hp-contract-reference">Số hợp đồng: <strong>{contract.so_hop_dong}</strong></p>
    <dl className="hp-contract-current-meta"><div><dt>Giá trị hợp đồng</dt><dd className="hp-contract-value">{money(contract.tong_usd)} <small>USD</small></dd></div><div><dt>Hoàn tất ký hai bên</dt><dd>{date(contract.hoan_tat_luc)}</dd></div></dl>
    <ContractDocuments contract={contract} download={download} onPreview={onPreview}/>
    {writable && uploadKind && <Upload contract={contract} kind={uploadKind} mutate={mutate} />}
    {writable && actions.length > 0 && <div className="hp-contract-actions">
      {actions.some(([a]) => ['YEU_CAU_LAI', 'TRA_HP'].includes(a)) && <label>Lý do yêu cầu nộp lại <textarea className="form-control" maxLength={2000} value={reason} onChange={e => setReason(e.target.value)} /></label>}
      <div>{actions.map(([action, label]) => <button key={action} type="button" className="btn btn-primary" disabled={['YEU_CAU_LAI', 'TRA_HP'].includes(action) && !reason.trim()} onClick={() => act(action, label)}>{label}</button>)}</div>
    </div>}
  </article>
}

function CreateContract({ current, currentId, disabled, mutate }) {
  function submit(event) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    form.set('hop_dong_hien_tai_id', currentId ?? '')
    form.set('phien_ban', String(current?.phien_ban || 0))
    mutate('', form, 'Đã tạo và gửi hợp đồng cho học viên. Học viên có thể tải về để ký.')
  }

  return <form onSubmit={submit}><fieldset disabled={disabled} className="hp-contract-form">
    <label>Số hợp đồng<input name="so_hop_dong" className="form-control" required maxLength={100} /></label>
    <label>Tổng giá trị USD (số nguyên, trên 2.000)<input name="tong_usd" className="form-control" type="number" required min="2001" max="9999999999999" step="1" inputMode="numeric" placeholder="Nhập tổng USD nguyên" /></label>
    <label>File hợp đồng gửi cho học viên (PDF/Word)<input name="files[]" className="form-control" type="file" accept=".pdf,.doc,.docx" required /></label>
    <p>Chọn một file PDF hoặc Word (.doc, .docx), tối đa 10 MB. Sau khi bấm gửi, học viên có thể tải hợp đồng về để ký.</p>
    {current && <label>Lý do bắt đầu lượt ký mới<textarea name="ly_do" className="form-control" required maxLength={2000} /></label>}
    <button type="submit" className="btn btn-primary">{current ? 'Tạo & gửi lượt ký mới' : 'Tạo và gửi hợp đồng'}</button>
  </fieldset></form>
}

function Upload({ contract, kind, mutate }) {
  const [files, setFiles] = useState([])
  function submit(event) {
    event.preventDefault()
    const payload = new FormData()
    payload.set('phien_ban', String(contract.phien_ban)); payload.set('loai', kind)
    files.forEach(file => payload.append('files[]', file))
    mutate(`/${contract.id}/tep`, payload, 'Đã lưu phiên bản mới. Bản cũ được giữ trong lịch sử.')
  }

  return <form onSubmit={submit} className="hp-contract-form">
    <label>Tải lên: {kinds[kind]}<input className="form-control" type="file" accept={kind === 'HP_GUI' ? '.pdf,.doc,.docx,.jpg,.jpeg,.png' : '.pdf,.jpg,.jpeg,.png'} multiple required onChange={e => setFiles(Array.from(e.target.files))} /></label>
    <p>{kind === 'HP_GUI' ? 'PDF, Word (.doc, .docx) hoặc ảnh JPG/PNG' : 'PDF hoặc ảnh JPG/PNG'}, tối đa 20 file, 10 MB/file và 20 MB tổng cộng. Chọn đầy đủ các trang theo đúng thứ tự.</p>
    {files.length > 0 && <ol>{files.map((f, i) => <li key={`${i}-${f.name}`}>{f.name}</li>)}</ol>}
    <button className="btn btn-primary" disabled={!files.length}>Tải bản mới lên</button>
  </form>
}
