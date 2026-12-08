import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../../api/client.js'
import AdminIcon from '../../components/AdminIcon.jsx'
import { studentPath } from './students.js'

const number = new Intl.NumberFormat('vi-VN')
export function StudentStatistics() {
  const [counts, setCounts] = useState(null)
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    // Use API pagination totals across all pages, independent of search/list filters.
    Promise.all(['', 'HOAT_DONG', 'BI_KHOA'].map(async (status) => {
      const { data } = await api.get('/hoc-sinh', { params: { per_page: 1, page: 1, ...(status ? { trang_thai: status } : {}) }, signal: controller.signal })
      const total = data?.data?.pagination?.total
      if (!Number.isSafeInteger(total) || total < 0) throw new Error('Invalid student total')
      return total
    })).then((totals) => { if (!controller.signal.aborted) setCounts(totals) })
      .catch(() => { if (!controller.signal.aborted) setFailed(true) })
    return () => controller.abort()
  }, [])
  return <section className="student-statistics" aria-label="Thống kê toàn bộ học sinh" aria-busy={!counts && !failed}>
    <div className="student-stat-grid">{[
      ['total', 'Tổng học sinh', 'students', 'Tất cả học sinh trong hệ thống'],
      ['active', 'Đang hoạt động', 'check', 'Tài khoản được phép đăng nhập'],
      ['locked', 'Bị khóa', 'close', 'Tài khoản đang tạm khóa'],
    ].map(([key, label, icon, note], index) => <div className={`student-stat student-stat-${key}`} key={key}>
      <div><h2>{label}</h2><strong data-student-metric={key}>{counts ? number.format(counts[index]) : '—'}</strong><p>{note}</p></div>
      <span className="student-stat-icon"><AdminIcon name={icon} /></span>
    </div>)}</div>
    {!counts && <p className="student-stat-message" role={failed ? 'alert' : 'status'}>{failed ? 'Chưa tải được thống kê. Chọn Làm mới để thử lại.' : 'Đang tải thống kê…'}</p>}
  </section>
}

function StudentIdentity({ student }) {
  const initials = student.ho_ten.trim().split(/\s+/).slice(-2).map((part) => part[0]).join('')
  return <div className="student-identity"><span className="student-avatar" aria-hidden="true">{initials}</span><div><Link className="student-name" to={`${studentPath}/${student.id}`}>{student.ho_ten}</Link><span className="student-email">{student.nguoi_dung.email}</span><span className="student-id">ID: {student.id}</span></div></div>
}
function StudentStatus({ student }) {
  return <span className={`student-status student-status-${student.nguoi_dung.trang_thai}`}><span aria-hidden="true" />{student.nguoi_dung.trang_thai === 'HOAT_DONG' ? 'Hoạt động' : 'Bị khóa'}</span>
}
function StudentActions({ student, busyId, changeStatus }) {
  const active = student.nguoi_dung.trang_thai === 'HOAT_DONG'
  return <div className="student-actions student-row-actions"><Link className="btn student-view" to={`${studentPath}/${student.id}`} aria-label={`Xem ${student.ho_ten}`}>Xem</Link><Link className="btn student-edit" to={`${studentPath}/${student.id}/sua`} aria-label={`Quản lý tài khoản ${student.ho_ten}`}>Tài khoản</Link><button type="button" className={`btn ${active ? 'student-lock' : 'student-unlock'}`} disabled={busyId !== null} onClick={() => changeStatus(student)} aria-label={`${active ? 'Khóa' : 'Mở khóa'} ${student.ho_ten}`}>{busyId === student.id ? 'Đang xử lý…' : active ? 'Khóa' : 'Mở khóa'}</button></div>
}
export function StudentResults({ result, search, status, busyId, changeStatus }) {
  const { items, pagination } = result
  return <>
    <div className="student-results-heading"><h2>Danh sách học sinh <span>{number.format(pagination.total)}</span></h2><p>Trang {pagination.current_page} / {pagination.last_page}{search || status ? ' · Đã áp dụng bộ lọc' : ''}</p></div>
    <div className="student-table-wrap" role="region" aria-label="Danh sách học sinh, có thể cuộn ngang" tabIndex={0}>
      <table className="table student-table"><thead><tr>{['Học sinh', 'Số điện thoại', 'Hệ du học mong muốn', 'Trạng thái', 'Thao tác'].map((label) => <th scope="col" key={label}>{label}</th>)}</tr></thead>
        <tbody>{items.map((student) => <tr key={student.id}>
          <td><StudentIdentity student={student} /></td><td>{student.so_dien_thoai || <span className="student-missing">Chưa cập nhật</span>}</td><td>{student.he_du_hoc_mong_muon?.ten_he || <span className="student-missing">Chưa cập nhật</span>}</td>
          <td><StudentStatus student={student} /></td><td><StudentActions student={student} busyId={busyId} changeStatus={changeStatus} /></td>
        </tr>)}</tbody>
      </table>
    </div>
    <div className="student-mobile-list">{items.map((student) => <article className="student-mobile-card" key={student.id} aria-label={`Học sinh ${student.ho_ten}`}>
      <StudentIdentity student={student} /><StudentStatus student={student} />
      <dl><div><dt>Số điện thoại</dt><dd>{student.so_dien_thoai || 'Chưa cập nhật'}</dd></div><div><dt>Hệ du học mong muốn</dt><dd>{student.he_du_hoc_mong_muon?.ten_he || 'Chưa cập nhật'}</dd></div></dl>
      <StudentActions student={student} busyId={busyId} changeStatus={changeStatus} />
    </article>)}</div>
  </>
}
