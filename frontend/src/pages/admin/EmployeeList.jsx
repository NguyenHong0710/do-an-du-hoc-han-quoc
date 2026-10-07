import { useEffect, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import api from '../../api/client.js'
import './schools.css'
import './employees.css'

const basePath = '/admin/nhan-vien'
const emptyFilters = { search: '', trang_thai: '' }

export default function EmployeeList() {
  const { state } = useLocation()
  const [filters, setFilters] = useState(emptyFilters)
  const [query, setQuery] = useState({ ...emptyFilters, page: 1 })
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    api.get('/admin/nhan-vien', { params: query, signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setResult(data.data)
    }).catch((failure) => {
      if (!controller.signal.aborted) setError(failure.response?.data?.message || 'Không tải được danh sách nhân viên. Vui lòng thử lại.')
    }).finally(() => { if (!controller.signal.aborted) setLoading(false) })
    return () => controller.abort()
  }, [query, revision])

  function load(nextQuery = query) {
    setError('')
    setLoading(true)
    setQuery(nextQuery)
    setRevision((current) => current + 1)
  }

  function filter(event) {
    setFilters((current) => ({ ...current, [event.target.name]: event.target.value }))
  }

  const pagination = result?.pagination
  return <section className="school-admin employee-admin">
    <div className="admin-page-heading school-heading">
      <div><p className="eyebrow">NHÂN VIÊN</p><h1>Quản lý nhân viên</h1><p className="text-muted mb-0">Thông tin nhân viên và tình trạng làm việc tại trung tâm.</p></div>
      <Link to={`${basePath}/them`} className="btn btn-primary">Thêm nhân viên</Link>
    </div>
    {state?.notice && <div className="alert alert-success" role="status">{state.notice}</div>}
    <form className="school-filters employee-filters" onSubmit={(event) => { event.preventDefault(); load({ ...filters, search: filters.search.trim(), page: 1 }) }}>
      <div><label className="form-label" htmlFor="employee-search">Tìm kiếm nhân viên</label><input id="employee-search" className="form-control" type="search" name="search" value={filters.search} onChange={filter} maxLength={255} placeholder="Nhập mã nhân viên, họ tên hoặc email..." /></div>
      <div><label className="form-label" htmlFor="employee-status-filter">Trạng thái làm việc</label><select id="employee-status-filter" className="form-select" name="trang_thai" value={filters.trang_thai} onChange={filter}><option value="">Tất cả trạng thái</option><option value="DANG_LAM">Đang làm</option><option value="NGHI_LAM">Nghỉ làm</option></select></div>
      <div className="school-filter-actions"><button className="btn btn-primary" disabled={loading}>Tìm / Lọc</button><button type="button" className="btn btn-outline-primary" disabled={loading} onClick={() => { setFilters(emptyFilters); load({ ...emptyFilters, page: 1 }) }}>Đặt lại</button></div>
    </form>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link btn-sm" onClick={() => load()}>Thử lại</button></div>
      : loading ? <p className="py-4 text-muted" role="status">Đang tải danh sách nhân viên…</p>
        : result?.items.length ? <>
          <p className="text-muted small" role="status">{pagination.total} nhân viên · Trang {pagination.current_page} / {pagination.last_page}</p>
          <div className="employee-table-wrap" role="region" aria-label="Danh sách nhân viên, có thể cuộn ngang" tabIndex={0}>
            <table className="table employee-table"><thead><tr>{['Mã nhân viên', 'Họ tên', 'Email', 'Số điện thoại', 'Ngày vào làm', 'Trạng thái', 'Thao tác'].map((label) => <th scope="col" key={label}>{label}</th>)}</tr></thead>
              <tbody>{result.items.map((employee) => <tr key={employee.id}>
                <td>{employee.ma_nhan_vien}</td><td>{employee.ho_ten}</td>
                <td>{employee.nguoi_dung.email}{employee.nguoi_dung.trang_thai === 'BI_KHOA' && <small className="d-block text-muted">Tài khoản bị khóa</small>}</td>
                <td>{employee.so_dien_thoai || 'Chưa có'}</td><td>{employee.ngay_vao_lam ? employee.ngay_vao_lam.split('-').reverse().join('/') : 'Chưa có'}</td>
                <td><span className={`school-status ${employee.trang_thai === 'DANG_LAM' ? 'school-status-cong_khai' : 'school-status-an'}`}>{employee.trang_thai === 'DANG_LAM' ? 'Đang làm' : 'Nghỉ làm'}</span></td>
                <td><Link to={`${basePath}/${employee.id}/sua`} className="btn btn-outline-primary btn-sm">Sửa<span className="visually-hidden"> {employee.ho_ten}</span></Link></td>
              </tr>)}</tbody>
            </table>
          </div>
          {pagination.last_page > 1 && <nav className="school-pagination" aria-label="Phân trang nhân viên"><button type="button" className="btn btn-outline-primary btn-sm" disabled={query.page <= 1} onClick={() => load({ ...query, page: query.page - 1 })}>Trang trước</button><span>{pagination.current_page} / {pagination.last_page}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={query.page >= pagination.last_page} onClick={() => load({ ...query, page: query.page + 1 })}>Trang sau</button></nav>}
        </> : <div className="admin-placeholder"><h2>{query.search || query.trang_thai ? 'Không có nhân viên phù hợp' : 'Chưa có nhân viên'}</h2><p className="text-muted mb-0">Thử thay đổi bộ lọc hoặc chọn “Thêm nhân viên”.</p></div>}
  </section>
}
