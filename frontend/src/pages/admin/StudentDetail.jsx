import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { displayStudentField, studentGroups, studentPath } from './students.js'
import './students.css'

export default function StudentDetail() {
  const { id } = useParams()
  return <StudentDetailContent key={id} id={id} />
}

function StudentDetailContent({ id }) {
  const { state } = useLocation()
  const [student, setStudent] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)
  const [busy, setBusy] = useState(false)
  const [actionError, setActionError] = useState('')
  const [notice, setNotice] = useState('')
  const [conflict, setConflict] = useState(false)
  const submitting = useRef(false)
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/hoc-sinh/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setStudent(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy học sinh.' : 'Không tải được chi tiết học sinh. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [id, revision])

  async function changePermission() {
    if (submitting.current || conflict) return
    const allow = !student.cho_phep_chinh_sua
    if (!window.confirm(allow
      ? 'Mở quyền chỉnh sửa cho học sinh? Dữ liệu được giữ nguyên; mốc hoàn tất hiện tại (nếu có) sẽ được xóa để học sinh hoàn tất lại.'
      : 'Khóa quyền chỉnh sửa hồ sơ? Dữ liệu đã lưu được giữ nguyên. Học sinh vẫn đăng nhập và xem hồ sơ được.')) return
    submitting.current = true
    setBusy(true)
    setActionError('')
    setNotice('')
    try {
      const { data } = await api.patch(`/hoc-sinh/${id}/quyen-chinh-sua`, {
        cho_phep_chinh_sua: allow, phien_ban_hien_tai: student.phien_ban_ho_so,
      })
      setStudent(data.data)
      setNotice(data.message)
    } catch (failure) {
      setConflict(failure.response?.status === 409)
      setActionError(failure.response?.data?.message || 'Không cập nhật được quyền chỉnh sửa. Vui lòng thử lại.')
    } finally { submitting.current = false; setBusy(false) }
  }

  return <section className="student-admin">
    <div className="admin-page-heading student-heading"><div><p className="eyebrow">HỌC SINH</p><h1>Chi tiết học sinh</h1></div><div className="student-actions">{student && <Link className="btn btn-primary" to={`${studentPath}/${id}/sua`}>Chỉnh sửa</Link>}<Link className="btn btn-outline-primary" to={studentPath}>Về danh sách</Link></div></div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button></div>
      : !student ? <p className="text-muted" role="status">Đang tải chi tiết học sinh…</p> : <>
        <section className="student-panel">
          <h2>Quyền chỉnh sửa hồ sơ cá nhân</h2>
          {notice && <div className="alert alert-success" role="status">{notice}</div>}
          {actionError && <div className="alert alert-danger" role="alert">{actionError}</div>}
          <dl className="student-detail-grid">
            <div><dt>Quyền của học sinh</dt><dd>{student.cho_phep_chinh_sua ? 'Được chỉnh sửa và lưu nháp' : 'Chỉ được xem'}</dd></div>
            <div><dt>Trạng thái thông tin</dt><dd>{student.hoan_tat_luc ? `Đã hoàn tất lúc ${new Date(student.hoan_tat_luc).toLocaleString('vi-VN')}` : 'Chưa hoàn tất'}</dd></div>
          </dl>
          <p className="text-muted small mt-3">Hoàn tất không có nghĩa là Admin đã xác minh thông tin. Khóa quyền sửa chỉ ngăn học sinh sửa hồ sơ, không khóa tài khoản hoặc phiên đăng nhập.</p>
          <div className="student-actions">
            <button type="button" className="btn btn-outline-primary" disabled={busy || conflict} onClick={changePermission}>{busy ? 'Đang cập nhật…' : student.cho_phep_chinh_sua ? 'Khóa quyền chỉnh sửa' : 'Mở quyền chỉnh sửa'}</button>
            {conflict && <button type="button" className="btn btn-primary" onClick={() => { setStudent(null); setActionError(''); setConflict(false); setRevision((current) => current + 1) }}>Tải lại hồ sơ</button>}
          </div>
        </section>
        <section className="student-panel"><h2>Tài khoản</h2><dl className="student-detail-grid"><div><dt>ID học sinh</dt><dd>{student.id}</dd></div><div><dt>Email</dt><dd>{student.nguoi_dung.email}</dd></div><div><dt>Trạng thái tài khoản</dt><dd><span className={`student-status student-status-${student.nguoi_dung.trang_thai}`}>{student.nguoi_dung.trang_thai === 'HOAT_DONG' ? 'Hoạt động' : 'Bị khóa'}</span></dd></div></dl></section>
        {studentGroups.map((group) => <section className="student-panel" key={group.title}><h2>{group.title}</h2><dl className="student-detail-grid">{group.fields.map((field) => <div key={field.name}><dt>{field.label}</dt><dd>{displayStudentField(student, field)}</dd></div>)}</dl></section>)}
      </>}
  </section>
}
