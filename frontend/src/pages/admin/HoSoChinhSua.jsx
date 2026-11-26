import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import ChonDoiTuongHoSo from './ChonDoiTuongHoSo.jsx'
import { hoSoApi, hoSoPath } from './hoSo.js'
import './ho-so.css'
import './ho-so-editor.css'
import HoSoStaffSelect from './HoSoStaffSelect.jsx'
import AdminIcon from '../../components/AdminIcon.jsx'

export default function HoSoChinhSua() {
  const { id } = useParams()
  return <Loader key={id || 'new'} id={id} />
}

function Loader({ id }) {
  const [file, setFile] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  function reload() { setFile(null); setError(''); setRevision((value) => value + 1) }
  useEffect(() => {
    if (!id) return
    const controller = new AbortController()
    api.get(`${hoSoApi}/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setFile(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy hồ sơ.' : 'Không tải được hồ sơ.') })
    return () => controller.abort()
  }, [id, revision])
  return <section className={`ho-so-admin${id ? ' hp-dossier-editor' : ''}`}>
    {id ? <div className="hp-edit-heading"><Link className="hp-edit-back" to={`${hoSoPath}/${id}`}><AdminIcon name="arrow" />Quay lại chi tiết hồ sơ</Link><div><h1>Chỉnh sửa hồ sơ</h1></div></div> : <div className="admin-page-heading"><p className="eyebrow">HỒ SƠ DU HỌC</p><h1>Tạo hồ sơ du học</h1></div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button></div>
      : id && !file ? <p role="status">Đang tải hồ sơ…</p> : file?.trang_thai === 'DA_HUY' ? <div className="alert alert-info">Hồ sơ đã hủy chỉ được tra cứu. <Link to={`${hoSoPath}/${id}`}>Xem chi tiết</Link></div> : <Editor key={revision} file={file} onReload={reload} />}
  </section>
}

function Editor({ file, onReload }) {
  const navigate = useNavigate()
  const [student, setStudent] = useState(file?.hoc_sinh || null)
  const [staff, setStaff] = useState(file?.nhan_vien || null)
  const [note, setNote] = useState(file?.ghi_chu || '')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const [blocked, setBlocked] = useState(false)
  const submitting = useRef(false)
  const noteInput = useRef(null)
  useEffect(() => {
    if (!file || !noteInput.current) return
    const element = noteInput.current
    const resize = () => {
      element.style.height = 'auto'
      element.style.height = `${Math.min(320, Math.max(96, element.scrollHeight + 2))}px`
    }
    resize()
    const observer = new ResizeObserver(entries => {
      if (entries[0].contentRect.width !== lastWidth) { lastWidth = entries[0].contentRect.width; resize() }
    })
    let lastWidth = element.getBoundingClientRect().width
    observer.observe(element)
    return () => observer.disconnect()
  }, [file, note])
  async function save(event) {
    event.preventDefault()
    if (submitting.current || blocked) return
    if (!student || !staff) { setError('Vui lòng chọn học sinh và nhân viên phụ trách.'); return }
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const payload = file ? {
        ma_cap_nhat: file.ma_cap_nhat,
        ...(staff.id !== file.nhan_vien_id ? { nhan_vien_id: staff.id } : {}),
        ...(note !== (file.ghi_chu || '') ? { ghi_chu: note.trim() || null } : {}),
      } : { hoc_sinh_id: student.id, nhan_vien_id: staff.id, ghi_chu: note.trim() || null }
      const { data } = file ? await api.put(`${hoSoApi}/${file.id}`, payload) : await api.post(hoSoApi, payload)
      navigate(`${hoSoPath}/${data.data.id}`, { replace: true, state: { notice: data.message } })
    } catch (failure) {
      setBlocked(Boolean(file) && failure.response?.status !== 422)
      const details = failure.response?.data
      setErrors(details?.errors || {})
      setError(failure.response?.status === 422 ? 'Chưa lưu được hồ sơ. Vui lòng kiểm tra dữ liệu được báo lỗi.' : details?.message || 'Không xác nhận được kết quả lưu. Hãy kiểm tra danh sách trước khi thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }
  return <form onSubmit={save} aria-busy={busy} className={file ? 'hp-edit-card' : undefined}>
    {file ? <div className="hp-edit-identity"><AdminIcon name="folder" /><dl><div><dt>Mã hồ sơ</dt><dd>{file.ma_ho_so}</dd></div><div><dt>Học sinh</dt><dd>{file.hoc_sinh.ho_ten}</dd></div></dl></div> : <div className="alert alert-info">Chọn học sinh đã có; không bắt buộc hoàn tất thông tin cá nhân. Mã hồ sơ và ngày bắt đầu được tạo tự động. Chưa cần chọn trường.</div>}
    {error && <div className="alert alert-danger" role="alert">{error}{Object.entries(errors).map(([name, messages]) => <div key={name}>{messages[0]}</div>)} <Link to={hoSoPath}>Kiểm tra danh sách hồ sơ</Link></div>}
    {blocked && <p role="status">Hãy tải lại để lấy dữ liệu mới nhất. Nội dung chưa lưu sẽ được thay bằng dữ liệu trên hệ thống. <button type="button" className="btn btn-outline-primary" onClick={onReload}>Tải lại hồ sơ</button></p>}
    <div className={file ? 'hp-edit-fields' : 'ho-so-panel ho-so-grid'}>
      {!file && <ChonDoiTuongHoSo kind="hoc_sinh" value={student} onChange={setStudent} error={errors.hoc_sinh_id} disabled={busy} />}
      {file ? <HoSoStaffSelect value={staff} onChange={setStaff} error={errors.nhan_vien_id} disabled={busy || blocked} /> : <ChonDoiTuongHoSo kind="nhan_vien" value={staff} onChange={setStaff} error={errors.nhan_vien_id} disabled={busy || blocked} />}
      {!file && <p className="text-muted small">Nhân viên mới được chọn phải đang làm việc và có tài khoản hoạt động. Một học sinh chỉ có một hồ sơ đang xử lý hoặc tạm dừng.</p>}
      <div className="ho-so-wide"><label htmlFor="ho-so-note" className="form-label">Ghi chú tổng quát</label><textarea ref={noteInput} id="ho-so-note" rows={file ? 3 : 4} maxLength={16000} className={`form-control${errors.ghi_chu ? ' is-invalid' : ''}`} value={note} onChange={(event) => setNote(event.target.value)} disabled={busy || blocked} />{errors.ghi_chu && <div className="invalid-feedback">{errors.ghi_chu[0]}</div>}</div>
    </div>
    <div className={file ? 'hp-edit-actions' : 'ho-so-actions'}>{file && !busy && <Link className="btn btn-outline-primary" to={`${hoSoPath}/${file.id}`}>Hủy</Link>}<button className="btn btn-primary" disabled={busy || blocked}>{busy ? 'Đang lưu…' : file ? 'Lưu thay đổi' : 'Tạo hồ sơ'}</button>{!file && !busy && <Link className="btn btn-outline-primary" to={hoSoPath}>Hủy</Link>}</div>
  </form>
}
