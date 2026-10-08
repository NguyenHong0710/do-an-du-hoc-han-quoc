import { useEffect, useState } from 'react'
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
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/hoc-sinh/${id}`, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setStudent(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.status === 404 ? 'Không tìm thấy học sinh.' : 'Không tải được chi tiết học sinh. Vui lòng thử lại.')
    })
    return () => controller.abort()
  }, [id, revision])

  return <section className="student-admin">
    <div className="admin-page-heading student-heading"><div><p className="eyebrow">HỌC SINH</p><h1>Chi tiết học sinh</h1></div><div className="student-actions">{student && <Link className="btn btn-primary" to={`${studentPath}/${id}/sua`}>Chỉnh sửa</Link>}<Link className="btn btn-outline-primary" to={studentPath}>Về danh sách</Link></div></div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => { setError(''); setRevision((current) => current + 1) }}>Thử lại</button></div>
      : !student ? <p className="text-muted" role="status">Đang tải chi tiết học sinh…</p> : <>
        <section className="student-panel"><h2>Tài khoản</h2><dl className="student-detail-grid"><div><dt>ID học sinh</dt><dd>{student.id}</dd></div><div><dt>Email</dt><dd>{student.nguoi_dung.email}</dd></div><div><dt>Trạng thái tài khoản</dt><dd><span className={`student-status student-status-${student.nguoi_dung.trang_thai}`}>{student.nguoi_dung.trang_thai === 'HOAT_DONG' ? 'Hoạt động' : 'Bị khóa'}</span></dd></div></dl></section>
        {studentGroups.map((group) => <section className="student-panel" key={group.title}><h2>{group.title}</h2><dl className="student-detail-grid">{group.fields.map((field) => <div key={field.name}><dt>{field.label}</dt><dd>{displayStudentField(student, field)}</dd></div>)}</dl></section>)}
      </>}
  </section>
}
