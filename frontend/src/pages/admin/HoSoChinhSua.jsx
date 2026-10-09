import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import ChonDoiTuongHoSo from './ChonDoiTuongHoSo.jsx'
import { hoSoApi, hoSoPath } from './hoSo.js'
import './ho-so.css'

export default function HoSoChinhSua() {
  const { id } = useParams()
  return <Loader key={id || 'new'} id={id} />
}

function Loader({ id }) {
  const [file, setFile] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    if (!id) return
    const controller = new AbortController()
    api.get(`${hoSoApi}/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setFile(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy hồ sơ.' : 'Không tải được hồ sơ.') })
    return () => controller.abort()
  }, [id, revision])
  return <section className="ho-so-admin">
    <div className="admin-page-heading"><p className="eyebrow">HỒ SƠ DU HỌC</p><h1>{id ? 'Chỉnh sửa hồ sơ' : 'Tạo hồ sơ du học'}</h1></div>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button></div>
      : id && !file ? <p role="status">Đang tải hồ sơ…</p> : file?.trang_thai === 'DA_HUY' ? <div className="alert alert-info">Hồ sơ đã hủy chỉ được tra cứu. <Link to={`${hoSoPath}/${id}`}>Xem chi tiết</Link></div> : <Editor file={file} />}
  </section>
}

function Editor({ file }) {
  const navigate = useNavigate()
  const [student, setStudent] = useState(file?.hoc_sinh || null)
  const [staff, setStaff] = useState(file?.nhan_vien || null)
  const [note, setNote] = useState(file?.ghi_chu || '')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [errors, setErrors] = useState({})
  const submitting = useRef(false)
  async function save(event) {
    event.preventDefault()
    if (submitting.current) return
    if (!student || !staff) { setError('Vui lòng chọn học sinh và nhân viên phụ trách.'); return }
    submitting.current = true
    setBusy(true)
    setError('')
    setErrors({})
    try {
      const payload = file ? {
        ...(staff.id !== file.nhan_vien_id ? { nhan_vien_id: staff.id } : {}),
        ...(note !== (file.ghi_chu || '') ? { ghi_chu: note.trim() || null } : {}),
      } : { hoc_sinh_id: student.id, nhan_vien_id: staff.id, ghi_chu: note.trim() || null }
      const { data } = file ? await api.put(`${hoSoApi}/${file.id}`, payload) : await api.post(hoSoApi, payload)
      navigate(`${hoSoPath}/${data.data.id}`, { replace: true, state: { notice: data.message } })
    } catch (failure) {
      const details = failure.response?.data
      setErrors(details?.errors || {})
      setError(failure.response?.status === 422 ? 'Chưa lưu được hồ sơ. Vui lòng kiểm tra dữ liệu được báo lỗi.' : details?.message || 'Không xác nhận được kết quả lưu. Hãy kiểm tra danh sách trước khi thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }
  return <form onSubmit={save} aria-busy={busy}>
    <div className="alert alert-info">{file ? `${file.ma_ho_so} — ${file.hoc_sinh.ho_ten}. Mã hồ sơ, học sinh và ngày bắt đầu được giữ nguyên.` : 'Chọn học sinh đã có; không bắt buộc hoàn tất thông tin cá nhân. Mã hồ sơ và ngày bắt đầu được tạo tự động. Chưa cần chọn trường.'}</div>
    {error && <div className="alert alert-danger" role="alert">{error}{Object.entries(errors).map(([name, messages]) => <div key={name}>{messages[0]}</div>)} <Link to={hoSoPath}>Kiểm tra danh sách hồ sơ</Link></div>}
    <div className="ho-so-panel ho-so-grid">
      {!file && <ChonDoiTuongHoSo kind="hoc_sinh" value={student} onChange={setStudent} error={errors.hoc_sinh_id} disabled={busy} />}
      <ChonDoiTuongHoSo kind="nhan_vien" value={staff} onChange={setStaff} error={errors.nhan_vien_id} disabled={busy} />
      <p className="text-muted small">Nhân viên mới được chọn phải đang làm việc và có tài khoản hoạt động. Một học sinh chỉ có một hồ sơ đang xử lý hoặc tạm dừng.</p>
      <div className="ho-so-wide"><label htmlFor="ho-so-note" className="form-label">Ghi chú tổng quát</label><textarea id="ho-so-note" rows={4} maxLength={16000} className={`form-control${errors.ghi_chu ? ' is-invalid' : ''}`} value={note} onChange={(event) => setNote(event.target.value)} disabled={busy} />{errors.ghi_chu && <div className="invalid-feedback">{errors.ghi_chu[0]}</div>}</div>
    </div>
    <div className="ho-so-actions"><button className="btn btn-primary" disabled={busy}>{busy ? 'Đang lưu…' : file ? 'Lưu thay đổi' : 'Tạo hồ sơ'}</button>{!busy && <Link className="btn btn-outline-primary" to={file ? `${hoSoPath}/${file.id}` : hoSoPath}>Hủy</Link>}</div>
  </form>
}
