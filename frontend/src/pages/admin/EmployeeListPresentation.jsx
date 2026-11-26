import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'

const basePath = '/admin/nhan-vien'
const number = new Intl.NumberFormat('vi-VN')
const workStatuses = { DANG_LAM: 'Đang làm', NGHI_LAM: 'Đã nghỉ' }

export function EmployeeStatistics({ onRetry }) {
  const [counts, setCounts] = useState(null)
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    // Work status belongs to nhan_vien, independently of account lock status.
    // Read full pagination totals; never derive totals from this page's items.
    Promise.all(['', 'DANG_LAM', 'NGHI_LAM'].map(async (status) => {
      const { data } = await api.get('/admin/nhan-vien', { params: { page: 1, per_page: 1, ...(status ? { trang_thai: status } : {}) }, signal: controller.signal })
      const total = data?.data?.pagination?.total
      if (!Number.isSafeInteger(total) || total < 0) throw new Error('Invalid employee total')
      return total
    })).then((totals) => { if (!controller.signal.aborted) setCounts(totals) })
      .catch(() => { if (!controller.signal.aborted) setFailed(true) })
    return () => controller.abort()
  }, [])
  return <section className="employee-statistics" aria-label="Thống kê toàn bộ nhân viên" aria-busy={!counts && !failed}>
    <div className="employee-stat-grid">{[
      ['total', 'Tổng số nhân viên', 'staff', 'Toàn bộ nhân viên trong hệ thống'],
      ['active', 'Nhân viên đang làm', 'check', 'Đang làm việc tại trung tâm'],
      ['left', 'Nhân viên đã nghỉ', 'logout', 'Đã kết thúc làm việc tại trung tâm'],
    ].map(([key, label, icon, note], index) => <div className={`employee-stat employee-stat-${key}`} key={key}>
      <div><h2>{label}</h2><strong data-employee-metric={key}>{counts ? number.format(counts[index]) : '—'}</strong><p>{note}</p></div>
      <span className="employee-stat-icon"><AdminIcon name={icon} /></span>
    </div>)}</div>
    {!counts && <div className="employee-stat-message" role={failed ? 'alert' : 'status'}>{failed ? <>Chưa tải được thống kê. <button className="btn btn-link" type="button" onClick={onRetry}>Thử lại thống kê</button></> : 'Đang tải thống kê…'}</div>}
  </section>
}

function EmployeeIdentity({ employee }) {
  const initials = employee.ho_ten.trim().split(/\s+/).slice(-2).map((part) => part[0]).join('')
  return <div className="employee-identity"><span className="employee-avatar" aria-hidden="true">{initials}</span><div>
    <strong className="employee-name">{employee.ho_ten}</strong>
    <span className="employee-code">{employee.ma_nhan_vien}</span>
    <span className="employee-email">{employee.nguoi_dung.email}</span>
    {employee.nguoi_dung.trang_thai === 'BI_KHOA' && <span className="employee-account-note">Tài khoản bị khóa</span>}
  </div></div>
}
function EmployeeStatus({ employee }) {
  return <span className={`employee-status employee-status-${employee.trang_thai}`}><span aria-hidden="true" />{workStatuses[employee.trang_thai] || 'Chưa cập nhật'}</span>
}
function EmployeeEdit({ employee }) {
  return <Link to={`${basePath}/${employee.id}/sua`} className="btn employee-edit" aria-label={`Sửa ${employee.ho_ten}`}>Sửa</Link>
}
function joinedDate(value) {
  return value ? value.split('-').reverse().join('/') : 'Chưa cập nhật'
}
export function EmployeeResults({ result, query }) {
  const { items, pagination } = result
  return <>
    <div className="employee-results-heading"><h2>Danh sách nhân viên <span>{number.format(pagination.total)}</span></h2><p role="status">Trang {pagination.current_page} / {pagination.last_page}{query.search || query.trang_thai ? ' · Đã áp dụng bộ lọc' : ''}</p></div>
    <div className="employee-table-wrap" role="region" aria-label="Danh sách nhân viên, có thể cuộn ngang" tabIndex={0}>
      <table className="table employee-table"><thead><tr>{['Nhân viên', 'Số điện thoại', 'Ngày vào làm', 'Trạng thái', 'Thao tác'].map((label) => <th scope="col" key={label}>{label}</th>)}</tr></thead>
        <tbody>{items.map((employee) => <tr key={employee.id}>
          <td><EmployeeIdentity employee={employee} /></td><td>{employee.so_dien_thoai || <span className="employee-missing">Chưa cập nhật</span>}</td>
          <td>{employee.ngay_vao_lam ? <time dateTime={employee.ngay_vao_lam}>{joinedDate(employee.ngay_vao_lam)}</time> : <span className="employee-missing">Chưa cập nhật</span>}</td>
          <td><EmployeeStatus employee={employee} /></td><td><EmployeeEdit employee={employee} /></td>
        </tr>)}</tbody>
      </table>
    </div>
    <div className="employee-mobile-list">{items.map((employee) => <article className="employee-mobile-card" key={employee.id} aria-label={`Nhân viên ${employee.ho_ten}`}>
      <EmployeeIdentity employee={employee} /><EmployeeStatus employee={employee} />
      <dl><div><dt>Số điện thoại</dt><dd>{employee.so_dien_thoai || 'Chưa cập nhật'}</dd></div><div><dt>Ngày vào làm</dt><dd>{joinedDate(employee.ngay_vao_lam)}</dd></div></dl>
      <div className="employee-card-actions"><EmployeeEdit employee={employee} /></div>
    </article>)}</div>
  </>
}
