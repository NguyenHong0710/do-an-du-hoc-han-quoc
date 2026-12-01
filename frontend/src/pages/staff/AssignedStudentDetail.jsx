import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import { ProfileCard, ProfilePermissionStatus, StudentSummary, StudentProfileLayout } from '../../components/StudentProfileView.jsx'
import './assigned-student-detail.css'

export default function AssignedStudentDetail() {
  const { id } = useParams()
  return <AssignedStudent key={id} id={id} />
}
function AssignedStudent({ id }) {
  const [student, setStudent] = useState(null), [error, setError] = useState(''), [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get('/ho-so-du-hoc/' + id + '/hoc-sinh', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setStudent(data.data) })
      .catch(failure => { if (!controller.signal.aborted) setError([403, 404].includes(failure.response?.status) ? 'Hồ sơ không tồn tại hoặc không còn thuộc phạm vi phụ trách của bạn.' : 'Không tải được thông tin học sinh. Vui lòng thử lại.') })
    return () => controller.abort()
  }, [id, revision])
  return <section className="container staff-student-detail sp-view">
    <header className="staff-student-heading"><h1>Thông tin học sinh</h1><Link className="btn btn-outline-primary" to="/staff">Về danh sách hồ sơ</Link></header>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={() => { setError(''); setStudent(null); setRevision(v => v + 1) }}>Thử lại</button></div> : !student ? <p role="status">Đang tải thông tin học sinh…</p> : <>
      <StudentSummary student={student} showId={false} />
      <StudentProfileLayout student={student} permission={<ProfileCard title="Trạng thái hồ sơ cá nhân" icon="folder"><ProfilePermissionStatus student={student} /></ProfileCard>} />
    </>}
  </section>
}
