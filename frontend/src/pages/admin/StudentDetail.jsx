import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useState } from 'react'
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
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/hoc-sinh/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setStudent(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy học sinh.' : 'Không tải được chi tiết học sinh. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [id, revision])

  return <section className="student-admin sp-view">
    <div className="admin-page-heading management-intro student-heading"><ManagementPageTitle>Chi tiết học sinh</ManagementPageTitle><div className="student-actions">{student && <Link className="btn btn-primary" to={`${studentPath}/${id}/sua`}>Quản lý tài khoản</Link>}<Link className="btn btn-outline-primary" to={studentPath}>Về danh sách</Link></div></div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button></div>
      : !student ? <p className="text-muted" role="status">Đang tải chi tiết học sinh…</p> : <>
        <StudentSummary student={student} />
        <StudentProfileLayout student={student} permission={<ProfileCard title="Trạng thái hồ sơ cá nhân" icon="folder">
          <ProfilePermissionStatus student={student} />
          <p className="sp-help">Học sinh tự cập nhật thông tin cá nhân. Admin chỉ xem thông tin này; email và trạng thái tài khoản được quản lý riêng.</p>
        </ProfileCard>} />
      </>}
  </section>
}
