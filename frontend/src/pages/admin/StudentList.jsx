import ManagementPageTitle from '../../components/ManagementPageTitle.jsx'
import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import { studentPath } from './students.js'
import './students.css'
import { StudentStatistics, StudentResults } from './StudentListPresentation.jsx'
import './student-list.css'

export default function StudentList() {
  const [params, setParams] = useSearchParams()
  const search = params.get('search') || ''
  const status = params.get('trang_thai') || ''
  const page = Math.max(1, Number(params.get('page')) || 1)
  return <StudentListContent key={JSON.stringify([search, status, page])} search={search} status={status} page={page} setParams={setParams} />
}

function StudentListContent({ search, status, page, setParams }) {
  const { state } = useLocation()
  const [filters, setFilters] = useState({ search, trang_thai: status })
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [actionError, setActionError] = useState('')
  const [notice, setNotice] = useState(state?.notice || '')
  const [busyId, setBusyId] = useState(null)
  const submitting = useRef(false)

  useEffect(() => {
    const controller = new AbortController()
    api.get('/hoc-sinh', { params: { search, trang_thai: status, page }, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.data?.message || 'Không tải được danh sách học sinh. Vui lòng thử lại.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [search, status, page, revision])

  function reload(next = { search, trang_thai: status, page }) {
    setLoading(true)
    setError('')
    setFilters({ search: next.search, trang_thai: next.trang_thai })
    setParams(Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')))
    setRevision((current) => current + 1)
  }

  async function changeStatus(student) {
    if (submitting.current) return
    const lock = student.nguoi_dung.trang_thai === 'HOAT_DONG'
    if (lock && !window.confirm(`Khóa tài khoản của ${student.ho_ten}? Học sinh sẽ bị đăng xuất và không thể đăng nhập cho đến khi được mở khóa.`)) return
    submitting.current = true
    setBusyId(student.id)
    setActionError('')
    setNotice('')
    try {
      const { data } = await api.patch(`/hoc-sinh/${student.id}/trang-thai`, { trang_thai: lock ? 'BI_KHOA' : 'HOAT_DONG' })
      if (!data.success) throw new Error('Không thể xác nhận trạng thái tài khoản.')
      setNotice(lock ? 'Đã khóa tài khoản và thu hồi phiên đăng nhập của học sinh.' : 'Đã mở khóa tài khoản. Học sinh cần đăng nhập lại.')
      reload()
    } catch (failure) {
      setActionError(failure.response?.data?.message || 'Không cập nhật được trạng thái. Vui lòng làm mới danh sách và thử lại.')
    } finally { submitting.current = false; setBusyId(null) }
  }

  const pagination = result?.pagination
  return <section className="student-admin student-list-page">
    <div className="admin-page-heading management-intro student-heading"><div><ManagementPageTitle>Quản lý học sinh</ManagementPageTitle><p className="student-heading-note">Tra cứu thông tin, theo dõi và quản lý tài khoản học sinh.</p></div><Link to={`${studentPath}/them`} className="btn student-add"><span aria-hidden="true">+</span> Thêm học sinh</Link></div>
    <StudentStatistics key={revision} />
    {notice && <div className="alert alert-success" role="status">{notice}</div>}
    {actionError && <div className="alert alert-danger" role="alert">{actionError}</div>}
    <form className="student-filters" onSubmit={(event) => { event.preventDefault(); reload({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <div><label className="form-label" htmlFor="student-search">Tìm kiếm học sinh</label><input id="student-search" className="form-control" type="search" maxLength={255} placeholder="Họ tên, email hoặc số điện thoại" value={filters.search} onChange={(event) => setFilters({ ...filters, search: event.target.value })} /></div>
      <div><label className="form-label" htmlFor="student-filter-status">Trạng thái tài khoản</label><select id="student-filter-status" className="form-select" value={filters.trang_thai} onChange={(event) => setFilters({ ...filters, trang_thai: event.target.value })}><option value="">Tất cả trạng thái</option><option value="HOAT_DONG">Hoạt động</option><option value="BI_KHOA">Bị khóa</option></select></div>
      <div className="student-actions"><button className="btn btn-primary" disabled={loading || busyId !== null}>Tìm / Lọc</button><button type="button" className="btn btn-outline-primary" disabled={loading || busyId !== null} onClick={() => reload({ search: '', trang_thai: '', page: 1 })}>Đặt lại</button><button type="button" className="btn btn-outline-primary" disabled={loading || busyId !== null} onClick={() => reload()}>Làm mới</button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button className="btn btn-link btn-sm" onClick={() => reload()}>Thử lại</button></div>
      : loading ? <p className="py-4 text-muted" role="status">Đang tải danh sách học sinh…</p>
        : result?.items.length ? <StudentResults result={result} search={search} status={status} busyId={busyId} changeStatus={changeStatus} /> : <div className="admin-placeholder"><h2>{search || status ? 'Không có học sinh phù hợp' : 'Chưa có học sinh'}</h2><p className="text-muted">Thử đặt lại bộ lọc hoặc thêm học sinh. Học sinh tự đăng ký sẽ xuất hiện tại đây.</p></div>}
    {!error && !loading && pagination && (pagination.last_page > 1 || page > 1) && <nav className="student-pagination" aria-label="Phân trang học sinh"><button className="btn btn-outline-primary btn-sm" disabled={page <= 1 || busyId !== null} onClick={() => reload({ search, trang_thai: status, page: page - 1 })}>Trang trước</button><span>Trang {pagination.current_page} / {pagination.last_page}</span><button className="btn btn-outline-primary btn-sm" disabled={page >= pagination.last_page || busyId !== null} onClick={() => reload({ search, trang_thai: status, page: page + 1 })}>Trang sau</button></nav>}
  </section>
}
