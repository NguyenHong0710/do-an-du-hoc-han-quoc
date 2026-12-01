import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { studentPath } from './students.js'
import { ProfileCard, ProfilePermissionStatus, StudentSummary, StudentProfileLayout } from '../../components/StudentProfileView.jsx'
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

  return <section className="student-admin sp-view">
    <div className="admin-page-heading management-intro student-heading"><ManagementPageTitle>Chi tiết học sinh</ManagementPageTitle><div className="student-actions">{student && <Link className="btn btn-primary" to={`${studentPath}/${id}/sua`}>Chỉnh sửa</Link>}<Link className="btn btn-outline-primary" to={studentPath}>Về danh sách</Link></div></div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button></div>
      : !student ? <p className="text-muted" role="status">Đang tải chi tiết học sinh…</p> : <>
        <StudentSummary student={student} />
        <StudentProfileLayout student={student} permission={<ProfileCard title="Quyền chỉnh sửa hồ sơ cá nhân" icon="folder">
          {notice && <div className="alert alert-success" role="status">{notice}</div>}
          {actionError && <div className="alert alert-danger" role="alert">{actionError}</div>}
          <ProfilePermissionStatus student={student} />
          <p className="sp-help">Hoàn tất không có nghĩa là Admin đã xác minh thông tin. Khóa quyền sửa chỉ ngăn học sinh sửa hồ sơ, không khóa tài khoản hoặc phiên đăng nhập.</p>
          <div className="student-actions">
            <button type="button" className="btn btn-outline-primary" disabled={busy || conflict} onClick={changePermission}>{busy ? 'Đang cập nhật…' : student.cho_phep_chinh_sua ? 'Khóa quyền chỉnh sửa' : 'Mở quyền chỉnh sửa'}</button>
            {conflict && <button type="button" className="btn btn-primary" onClick={() => { setStudent(null); setActionError(''); setConflict(false); setRevision((current) => current + 1) }}>Tải lại hồ sơ</button>}
          </div>
        </ProfileCard>} />
      </>}
  </section>
}
