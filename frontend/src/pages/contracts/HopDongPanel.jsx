
import { useEffect, useRef, useState } from 'react'
import api from '../../api/client.js'
import { useAuth } from '../../components/AuthContext.js'
import './hop-dong.css'
import ThanhToanPanel from './ThanhToanPanel.jsx'

const states = { NHAP: 'Nháp', CHO_HOC_VIEN: 'Chờ học viên ký', CHO_KIEM_TRA: 'Chờ kiểm tra bản học viên ký', CAN_NOP_LAI: 'Cần học viên nộp lại', CHO_HP_KY: 'Chờ HP ký', CHO_ADMIN: 'Chờ Admin xác nhận', HOAN_TAT: 'Đã hoàn tất ký hai bên' }
const kinds = { HP_GUI: 'Hợp đồng HP gửi', HOC_VIEN_KY: 'Hợp đồng học viên đã ký', HAI_BEN_KY: 'Hợp đồng hoàn chỉnh hai bên đã ký' }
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
  const submitting = useRef(false)
  const base = `/ho-so-du-hoc/${hoSoId}/hop-dong`

  useEffect(() => {
    const controller = new AbortController()
    api.get(base, { signal: controller.signal }).then(response => {
      if (!controller.signal.aborted) { setData(response.data.data); setStale(false) }
    }).catch(error => { if (!controller.signal.aborted) { setData(null); setError(failureMessage(error)) } })
    return () => controller.abort()
  }, [base, revision])

  function reload() { setError(''); setMessage(''); setData(null); setRevision(v => v + 1) }

  async function mutate(path, payload, success) {
    if (submitting.current || stale) return
    submitting.current = true; setBusy(true); setError(''); setMessage('')
    try {
      await api.post(`${base}${path}`, payload)
      setMessage(success); setData(null); setRevision(v => v + 1)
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

  const current = data?.items?.[0]
  const writable = data?.co_the_ghi && !busy && !stale

  return <section className="hp-contract" aria-label="Hợp đồng & Thanh toán">
    <header className="hp-contract-heading"><div><h2>Hợp đồng & Thanh toán</h2><p>Ký hợp đồng, theo dõi các khoản phải đóng và khoản HP đã nhận.</p></div><button type="button" className="btn btn-outline-primary" onClick={reload} disabled={busy}>Tải lại</button></header>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    {stale && <p role="status">Vui lòng tải lại để kiểm tra kết quả trước khi tiếp tục.</p>}
    {message && <p role="status" className="alert alert-success">{message}</p>}
    {!data ? <p role="status">{error ? 'Không tải được thông tin hợp đồng.' : 'Đang tải hợp đồng…'}</p> : !data.san_sang ? <p role="status">Hợp đồng & Thanh toán chưa được mở trên hệ thống này.</p> : <>
      {!current && <p>Chưa có hợp đồng được gửi.</p>}
      {data.items.map((contract, index) => <Contract key={`${contract.id}-${contract.phien_ban}`} contract={contract} user={user}
        writable={writable && Number(data.hop_dong_hien_tai_id) === contract.id} expanded={index === 0} mutate={mutate} download={download} />)}
      {user.role === 'ADMIN' && data.co_the_ghi && <details className="hp-contract-card"><summary>{current ? 'Tạo & gửi lượt ký mới' : 'Tạo & gửi hợp đồng'}</summary>
        {current && <p>Lượt ký mới giữ nguyên các bản cũ. Học viên phải ký lại đúng nội dung mới.</p>}
        {data.ly_do_khoa_tao_luot_ky && <p role="status">{data.ly_do_khoa_tao_luot_ky}</p>}
        <CreateContract key={revision} current={current} currentId={data.hop_dong_hien_tai_id} disabled={!writable || data.co_the_tao_luot_ky !== true} mutate={mutate} />
      </details>}
      <ThanhToanPanel hoSoId={hoSoId} />
    </>}
  </section>
}

function Contract({ contract, user, writable, expanded, mutate, download }) {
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

  return <details className="hp-contract-card" open={expanded}>
    <summary>{contract.so_hop_dong} · Lượt ký {contract.luot_ky} · {states[contract.trang_thai]}</summary>
    <dl className="hp-contract-summary"><div><dt>Giá trị hợp đồng</dt><dd>{contract.tong_usd} USD</dd></div><div><dt>Hoàn tất ký hai bên</dt><dd>{date(contract.hoan_tat_luc)}</dd></div></dl>
    <div className="hp-contract-files">{Object.entries(kinds).map(([kind, label]) => <section key={kind}>
      <h3>{label}</h3>
      {!contract.teps.some(t => t.loai === kind) && <p>Chưa có bản được công bố.</p>}
      {contract.teps.filter(t => t.loai === kind).map(version => <div key={version.id} className="hp-contract-version">
        <strong>Phiên bản {version.phien_ban}</strong><small>{date(version.created_at)}</small>
        <ol>{version.files.map((file, index) => <li key={index}><button type="button" className="btn btn-link" onClick={() => download(contract, version, index, file.name)}>Tải {file.name}</button></li>)}</ol>
      </div>)}
    </section>)}</div>
    {writable && uploadKind && <Upload contract={contract} kind={uploadKind} mutate={mutate} />}
    {writable && actions.length > 0 && <div className="hp-contract-actions">
      {actions.some(([a]) => ['YEU_CAU_LAI', 'TRA_HP'].includes(a)) && <label>Lý do yêu cầu nộp lại <textarea className="form-control" maxLength={2000} value={reason} onChange={e => setReason(e.target.value)} /></label>}
      <div>{actions.map(([action, label]) => <button key={action} type="button" className="btn btn-primary" disabled={['YEU_CAU_LAI', 'TRA_HP'].includes(action) && !reason.trim()} onClick={() => act(action, label)}>{label}</button>)}</div>
    </div>}
  </details>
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
    <button type="submit" className="btn btn-primary">{current ? 'Tạo & gửi lượt ký mới' : 'Tạo & gửi hợp đồng'}</button>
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
